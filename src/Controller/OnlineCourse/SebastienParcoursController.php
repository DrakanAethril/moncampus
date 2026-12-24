<?php

declare(strict_types=1);

namespace App\Controller\OnlineCourse;

use App\Service\OnlineCourse\OnlineCoursePageHandles;
use App\Service\OnlineCourse\OnlineCoursePublicPage;
use App\Service\OnlineCourse\SebastienCoursePage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The courses of one parcours, `/courses/{handle}/parcours/{parcours}`, on the one page drawn in
 * « Sébastien » (App\Service\OnlineCourse\SebastienCoursePage).
 *
 * On any other page this address is the material of a course named « parcours » and is handed to the
 * controller that answers it. `test` is left out for the same reason: `…/{slug}/test` is a course's
 * test (App\Controller\OnlineCourse\PublicCourseTestController).
 */
class SebastienParcoursController extends AbstractController
{
    use PublicCourseTrait;

    #[Route(path: '/courses/{handle}/parcours/{parcours}', name: 'app_public_courses_parcours', requirements: ['handle' => '[a-z0-9]+(?:-[a-z0-9]+)*', 'parcours' => '(?!test$)[a-z0-9]+(?:-[a-z0-9]+)*'], methods: ['GET'], priority: 1)]
    public function __invoke(string $handle, string $parcours, Request $request, OnlineCoursePageHandles $handles, OnlineCoursePublicPage $publicPage, SebastienCoursePage $sebastien): Response
    {
        $page = $this->pageOrRedirect($handle, $request, $handles);
        if ($page instanceof RedirectResponse) {
            return $page;
        }

        if (!$sebastien->isShownFor($page)) {
            return $this->forward(PublicCourseController::class.'::show', ['handle' => $handle, 'slug' => 'parcours', 'material' => $parcours], $request->query->all());
        }

        foreach ($sebastien->parcours($publicPage->all($page)) as $one) {
            if ($one->slug === $parcours) {
                return $this->render('online_course/sebastien/parcours.html.twig', ['page' => $page, 'author' => $sebastien->author(), 'parcours' => $one]);
            }
        }

        throw $this->createNotFoundException();
    }
}
