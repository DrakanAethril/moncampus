<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\SeancePhaseTemplate;
use App\Entity\SeanceTemplate;
use App\Entity\SequenceFolder;
use App\Entity\SequenceInstance;
use App\Entity\SequenceTemplate;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Deleting séquences from the library's listing (`app_library_sequences_remove_many`): one row's
 * « Supprimer » and the ticked rows' « Supprimer la sélection » post to the same route.
 *
 * Three things are pinned: a selection goes whole, with its séances and phases; a selection naming
 * one séquence the person may not edit deletes **nothing**; and a copy already made for a class
 * survives its library séquence, which is what the confirmation promises.
 */
class SequenceLibraryRemoveTest extends FunctionalTestCase
{
    public function testTheTickedSequencesAreDeletedWithTheirSeances(): void
    {
        $teacher = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'seqdel.teacher');
        $folder = new SequenceFolder($teacher, 'Réseau');
        $folder->setCreatedBy($teacher);
        $this->entityManager()->persist($folder);
        $first = $this->sequence($teacher, 'Adressage IP', $folder);
        $second = $this->sequence($teacher, 'Routage', $folder);
        $kept = $this->sequence($teacher, 'VLAN', $folder);
        $copy = new SequenceInstance($this->createProgram([], [$teacher]), $teacher);
        $copy->setTitre('Adressage IP');
        $copy->setSourceTemplate($first);
        $this->entityManager()->persist($copy);
        $this->entityManager()->flush();
        $ids = [(int) $first->getId(), (int) $second->getId()];
        $keptId = (int) $kept->getId();
        $copyId = (int) $copy->getId();
        $folderId = (int) $folder->getId();
        // Read back by the request, as in real life: Doctrine never pushed the séances just
        // persisted into their séquence's collection, which is what carries them away.
        $this->entityManager()->clear();

        $this->client->loginUser($teacher);
        $this->client->request('GET', '/library/sequences/folder/'.$folderId);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-sequence-library-target="removeSelected"]');
        self::assertSelectorCount(3, '[data-sequence-library-target="pick"]');

        $this->client->request('POST', '/library/sequences/remove', [
            'ids' => $ids,
            'folder' => (string) $folderId,
            '_token' => $this->csrfToken('library_sequences_remove'),
        ]);

        self::assertResponseRedirects('/library/sequences/folder/'.$folderId);
        $em = $this->entityManager();
        $em->clear();
        foreach ($ids as $id) {
            self::assertNull($em->find(SequenceTemplate::class, $id));
            self::assertSame([], $em->getRepository(SeanceTemplate::class)->findBy(['sequenceTemplate' => $id]));
        }
        self::assertNotNull($em->find(SequenceTemplate::class, $keptId), 'an unticked séquence stays');
        $survivor = $em->find(SequenceInstance::class, $copyId);
        self::assertNotNull($survivor, 'the class copy is independent of its library séquence');
        self::assertNull($survivor->getSourceTemplate());
    }

    public function testASelectionNamingSomebodyElsesSequenceDeletesNothing(): void
    {
        $teacher = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'seqdel.mine');
        $colleague = $this->createUser(['ROLE_USER', 'ROLE_TEACHER'], 'seqdel.theirs');
        $mine = $this->sequence($teacher, 'Mine', null);
        $theirs = $this->sequence($colleague, 'Theirs', null);
        $this->entityManager()->flush();
        $mineId = (int) $mine->getId();
        $theirsId = (int) $theirs->getId();
        $this->entityManager()->clear();

        $this->client->loginUser($teacher);
        $this->client->request('GET', '/library/sequences');
        $this->client->request('POST', '/library/sequences/remove', [
            'ids' => [$mineId, $theirsId],
            '_token' => $this->csrfToken('library_sequences_remove'),
        ]);

        self::assertResponseStatusCodeSame(404);
        $em = $this->entityManager();
        $em->clear();
        self::assertNotNull($em->find(SequenceTemplate::class, $mineId));
        self::assertNotNull($em->find(SequenceTemplate::class, $theirsId));
    }

    private function sequence(User $teacher, string $title, ?SequenceFolder $folder): SequenceTemplate
    {
        $em = $this->entityManager();
        $sequence = new SequenceTemplate($teacher);
        $sequence->setTitre($title);
        $sequence->setFolder($folder);
        $em->persist($sequence);

        $seance = new SeanceTemplate($sequence);
        $seance->setTitre($title.' - séance 1');
        $seance->setOrdre(1);
        $em->persist($seance);

        $phase = new SeancePhaseTemplate($seance);
        $phase->setNom('Synthèse');
        $phase->setOrdre(1);
        $em->persist($phase);

        return $sequence;
    }

    private function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
