<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\OnlyOffice\OnlyOfficeCommandClient;
use App\Service\OnlyOffice\OnlyOfficeJwt;
use App\Service\OnlyOffice\OnlyOfficeSettings;
use App\Service\OnlyOffice\OnlyOfficeUnavailable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * **Diagnostic, not scheduled.** Says, from this server, whether the collaborative documents can
 * work (design/validated/collaborative-office-documents.md §12): the four ONLYOFFICE_* variables set,
 * OnlyOffice's command service answering on its internal address **and accepting our signature**
 * (the `version` command is refused under any other secret), Formatool's callback address answering
 * a signed callback, and the public address serving the editor's script.
 *
 * Exits non-zero when the first two fail - nothing can open then; the last two are warnings, since
 * this server does not always see itself or the public address the way OnlyOffice and the browsers
 * do.
 */
#[AsCommand(
    name: 'app:office-services:check',
    description: 'Vérifie la configuration OnlyOffice : variables, service de commande et signature, adresse de rappel, adresse publique.',
)]
class OfficeServicesCheckCommand extends Command
{
    public function __construct(
        private readonly OnlyOfficeSettings $settings,
        private readonly OnlyOfficeCommandClient $commands,
        private readonly OnlyOfficeJwt $jwt,
        private readonly HttpClientInterface $httpClient,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Documents collaboratifs : OnlyOffice');

        if (!$this->settings->isConfigured()) {
            $io->error('Variables manquantes : '.implode(', ', $this->settings->missing()).'. Les documents collaboratifs ne s\'ouvrent pas.');

            return Command::FAILURE;
        }
        $io->writeln(\sprintf('Adresse publique : %s', $this->settings->publicUrl()));
        $io->writeln(\sprintf('Adresse interne : %s', $this->settings->internalUrl()));
        $io->writeln(\sprintf('Adresse de rappel : %s', $this->settings->callbackBaseUrl()));

        try {
            $version = $this->commands->version();
            $io->success(\sprintf('Le service de commande répond et accepte la signature (OnlyOffice %s).', $version));
        } catch (OnlyOfficeUnavailable $exception) {
            $io->error('Le service de commande ne répond pas, ou refuse la signature : '.$exception->getMessage());
            $io->writeln('Vérifier ONLYOFFICE_INTERNAL_URL, le pare-feu entre Formatool et la VM, et que ONLYOFFICE_JWT_SECRET est le JWT_SECRET de la VM.');

            return Command::FAILURE;
        }

        $warnings = 0;

        // An unknown file: a callback that reaches Formatool and passes the signature answers 404
        // with {"error": 1}; one refused for its signature would answer 403.
        $body = ['key' => 'check-0', 'status' => 4];
        try {
            $status = $this->httpClient->request('POST', rtrim($this->settings->callbackBaseUrl(), '/').'/office/callback/0', [
                'json' => $body + ['token' => $this->jwt->sign($body)],
                'timeout' => 15,
            ])->getStatusCode();
            if (404 === $status) {
                $io->success('L\'adresse de rappel répond et accepte la signature.');
            } else {
                ++$warnings;
                $io->warning(\sprintf('L\'adresse de rappel a répondu %d (404 attendu).', $status));
            }
        } catch (\Throwable $exception) {
            ++$warnings;
            $io->warning('L\'adresse de rappel ne répond pas depuis ce serveur : '.$exception->getMessage());
        }

        try {
            $status = $this->httpClient->request('GET', $this->settings->apiScriptUrl(), ['timeout' => 15])->getStatusCode();
            if (200 === $status) {
                $io->success('L\'adresse publique sert le script de l\'éditeur.');
            } else {
                ++$warnings;
                $io->warning(\sprintf('L\'adresse publique a répondu %d pour api.js.', $status));
            }
        } catch (\Throwable $exception) {
            ++$warnings;
            $io->warning('L\'adresse publique ne répond pas depuis ce serveur (les navigateurs la voient peut-être) : '.$exception->getMessage());
        }

        if (0 === $warnings) {
            $io->success('Tout répond.');
        }

        return Command::SUCCESS;
    }
}
