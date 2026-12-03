<?php

declare(strict_types=1);

namespace App\Controller\Ufa;

use App\Attribute\RequiresFeature;
use App\Entity\User;
use App\Enum\Feature;
use App\Form\TutorContactEmailType;
use App\Repository\EnterpriseRepository;
use App\Repository\InternshipTutorLinkRepository;
use App\Repository\UserRepository;
use App\Service\EnterpriseContacts;
use App\Service\FormValue;
use App\Service\TutorContactEmail;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * A tutor seen from one employer's fiche (UFA › Entreprises › the employer): who they are, the
 * alternances they follow there, and their contact address, which the UFA corrects here. The sheet
 * is reached through the employer, and exists only for a tutor named on one of its alternances
 * (principal or secondary) - the same reading as the fiche's « Contacts » (EnterpriseContacts).
 *
 * @phpstan-import-type EnterpriseContact from EnterpriseContacts
 */
#[IsGranted(new Expression(self::STAFF_ACCESS_EXPRESSION))]
#[RequiresFeature(Feature::UfaBooklet)]
class EnterpriseTutorController extends AbstractController
{
    use UfaAlternanceTrait;

    #[Route(path: '/ufa/enterprises/{id}/tutors/{tutorId}', name: 'app_ufa_enterprise_tutor', requirements: ['id' => '\d+', 'tutorId' => '\d+'], methods: ['GET', 'POST'])]
    public function show(
        int $id,
        int $tutorId,
        Request $request,
        EnterpriseRepository $enterprises,
        InternshipTutorLinkRepository $tutorLinks,
        UserRepository $users,
        EnterpriseContacts $contacts,
        TutorContactEmail $contactEmail,
        EntityManagerInterface $entityManager,
    ): Response {
        $enterprise = $enterprises->findVisible($id, $this->currentUser()) ?? throw $this->createNotFoundException();
        $tutor = $users->find($tutorId) ?? throw $this->createNotFoundException();
        $contact = $this->contactOf($tutor, $contacts->fromLinks($tutorLinks->findAllForEnterprise($enterprise)));

        $form = $this->createForm(TutorContactEmailType::class, ['contactEmail' => $tutor->getContactEmail()], ['tutor' => $tutor]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($contactEmail->change($tutor, FormValue::trimmed($form, 'contactEmail'))) {
                $entityManager->flush();
                $this->addFlash('success', 'ufaTutorContactEmailUpdatedFlash');
            }

            return $this->redirectToRoute('app_ufa_enterprise_tutor', ['id' => $enterprise->getId(), 'tutorId' => $tutor->getId()]);
        }

        return $this->render('ufa/enterprise/tutor.html.twig', [
            'enterprise' => $enterprise,
            'tutor' => $tutor,
            'alternances' => $contact['alternances'],
            'form' => $form,
        ]);
    }

    /**
     * The tutor's line among the employer's contacts; somebody who is not one has no sheet here.
     *
     * @param list<EnterpriseContact> $contacts
     *
     * @return EnterpriseContact
     */
    private function contactOf(User $tutor, array $contacts): array
    {
        foreach ($contacts as $contact) {
            if ($contact['tutor'] === $tutor) {
                return $contact;
            }
        }

        throw $this->createNotFoundException();
    }
}
