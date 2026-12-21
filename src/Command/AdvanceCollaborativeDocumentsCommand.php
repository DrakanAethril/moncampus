<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\CollaborativeDocumentShareRepository;
use App\Repository\OfficeFileRepository;
use App\Service\CollaborativeDocument\CollaborativeDocumentFreezer;
use App\Service\CollaborativeDocument\CollaborativeDocumentLive;
use App\Service\OnlyOffice\OnlyOfficeCommandClient;
use App\Service\OnlyOffice\OnlyOfficeSettings;
use App\Service\OnlyOffice\OnlyOfficeUnavailable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * What no browser carries for the collaborative documents (design/validated/collaborative-office-
 * documents.md §4.5, §11), one pass a minute:
 *
 * - **the freeze**: the shares whose « Modifiable jusqu'au » has come are asked to freeze, and every
 *   file being frozen is brought one step further (CollaborativeDocumentFreezer::advance(): those
 *   still open are saved and closed by OnlyOffice, then frozen on the closing save - or as they are
 *   after five minutes without one);
 * - **the checkpoints**: a file somebody has been writing in for ten minutes is asked a forced save,
 *   so that a long session is never one save away from being lost;
 * - **the presence**: a file whose presence nobody has touched for an hour is asked of OnlyOffice; a
 *   key it no longer knows means nobody is in it any more, whatever the last callback said.
 *
 * Scheduled every minute (App\Scheduler\PlatformSchedule). Idempotent and locked
 * (SharedLockableTrait). An OnlyOffice that does not answer is logged and retried next minute,
 * never a non-zero exit.
 */
#[AsCommand(
    name: 'app:collaborative-documents:advance',
    description: 'Fige les exemplaires échus, demande les points de sauvegarde et vérifie la présence dans OnlyOffice.',
)]
class AdvanceCollaborativeDocumentsCommand extends Command
{
    use SharedLockableTrait;

    private const string CHECKPOINT_EVERY = '-10 minutes';
    private const string PRESENCE_STALE_AFTER = '-1 hour';

    public function __construct(
        private readonly CollaborativeDocumentShareRepository $shares,
        private readonly OfficeFileRepository $files,
        private readonly CollaborativeDocumentFreezer $freezer,
        private readonly CollaborativeDocumentLive $live,
        private readonly OnlyOfficeCommandClient $commands,
        private readonly OnlyOfficeSettings $settings,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$this->settings->isConfigured()) {
            $io->comment('OnlyOffice n\'est pas configuré : rien à faire.');

            return Command::SUCCESS;
        }

        if (!$this->lock()) {
            $io->comment('Une autre exécution est déjà en cours.');

            return Command::SUCCESS;
        }

        $now = $this->clock->now();

        $due = $this->shares->findEditingOver($now);
        foreach ($due as $share) {
            $this->freezer->requestFreeze($share, $now);
            $this->live->shareChanged($share);
        }

        $checkpoints = 0;
        $released = 0;
        foreach ($this->files->findInSessionOrFreezing() as $file) {
            if ($file->isFreezing()) {
                $this->freezer->advance($file, $now);

                continue;
            }
            if (!$file->hasSession()) {
                continue;
            }

            try {
                $lastActivity = $file->getLastActivityAt();
                if (null !== $lastActivity && $lastActivity <= $now->modify(self::PRESENCE_STALE_AFTER)
                    && OnlyOfficeCommandClient::KEY_NOT_FOUND === $this->commands->info($file->getEditingKey())) {
                    $file->setPresence([], $now);
                    $this->entityManager->flush();
                    $this->live->fileChanged($file);
                    ++$released;

                    continue;
                }

                $started = $file->getSessionStartedAt();
                $asked = $file->getCheckpointRequestedAt() ?? $started;
                if (null !== $asked && $asked <= $now->modify(self::CHECKPOINT_EVERY)) {
                    $this->commands->forceSave($file->getEditingKey());
                    $file->markCheckpointRequested($now);
                    $this->entityManager->flush();
                    ++$checkpoints;
                }
            } catch (OnlyOfficeUnavailable $exception) {
                $this->logger->warning('OnlyOffice did not answer the collaborative documents\' pass.', ['officeFile' => $file->getId(), 'exception' => $exception]);
            }
        }

        $io->comment(\sprintf('%d partage(s) à figer ; %d point(s) de sauvegarde demandé(s) ; %d présence(s) périmée(s) levée(s).', \count($due), $checkpoints, $released));

        return Command::SUCCESS;
    }
}
