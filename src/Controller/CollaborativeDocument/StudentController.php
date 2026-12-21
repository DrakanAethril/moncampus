<?php

declare(strict_types=1);

namespace App\Controller\CollaborativeDocument;

use App\Attribute\RequiresFeature;
use App\Entity\User;
use App\Enum\Feature;
use App\Service\CollaborativeDocument\StudentCollaborativeDocuments;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Ressources › « Documents collaboratifs » (§9): the copies a student may open now. */
#[IsGranted('ROLE_STUDENT')]
#[RequiresFeature(Feature::CollaborativeDocuments)]
class StudentController extends AbstractController
{
    #[Route(path: '/my-collaborative-documents', name: 'app_my_collaborative_documents', methods: ['GET'])]
    public function index(StudentCollaborativeDocuments $documents): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->render('collaborative_document/student_index.html.twig', [
            'rows' => $documents->of($user),
        ]);
    }
}
