<?php

declare(strict_types=1);

namespace App\Handler;

use App\Dto\MarkerFiltersDto;
use App\Repository\FileMarkerRepository;
use App\Service\MarkerService;

readonly class MainHandler
{
    public function __construct(
        private FileMarkerRepository $fileMarkerRepository,
        private MarkerService $markerService,
    ) {
    }

    public function getMarkers(): array
    {
        return $this->fileMarkerRepository->getAllPublishedVideos();
    }

    public function getAllVideos(array $markers): array
    {
        $videos = [];
        foreach ($markers as $fileMarker) {
            $videoId = $fileMarker->getAdditionalYoutube();
            if (empty($videoId)) {
                continue;
            }

            $videos[] = ['videoId' => $videoId];
        }

        return $videos;
    }

    public function getFilters(array $markers): MarkerFiltersDto
    {
        return $this->markerService->getFilters($markers);
    }
}
