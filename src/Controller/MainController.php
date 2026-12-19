<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Type\CategoryType;
use App\Handler\MainHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class MainController extends AbstractController
{
    public function __construct(
        private readonly MainHandler $handler,
    ) {
    }

    #[Route('/main', name: 'main_page', methods: ['GET'])]
    public function main(): Response
    {
        $markers = $this->handler->getMarkers();
        $filters = $this->handler->getFilters($markers);

        return $this->render('main/main.html.twig', [
            'markers' => $markers,
            'filters' => $filters,
            'categories' => CategoryType::getSingleNames(),
        ]);
    }

    #[Route('/about', name: 'about_page', methods: ['GET'])]
    public function about(): Response
    {
        return $this->render('main/about.html.twig', [
        ]);
    }

    #[Route('/videos.json', name: 'videos_json', methods: ['GET'])]
    public function videos(): Response
    {
        $markers = $this->handler->getMarkers();
        $videos = $this->handler->getAllVideos($markers);

        return new JsonResponse($videos);
    }
}
