<?php

declare(strict_types=1);

namespace App\Handler;

use App\Entity\Expedition;
use App\Entity\Report;
use App\Manager\ReportManager;
use App\Repository\ExpeditionRepository;
use App\Repository\UserRepository;
use App\Service\YoutubeService;
use Google\Service\Exception;

class YoutubeHandler
{
    public function __construct(
        private readonly YoutubeService $youtubeService,
        private readonly ReportManager $reportManager,
        private readonly ExpeditionRepository $expeditionRepository,
        private readonly UserRepository $userRepository,
    ) {
    }

    /**
     * @return array<Report>
     *
     * @throws Exception
     * @throws \Google\Exception|\Doctrine\DBAL\Exception
     */
    public function getAllVideosFromChannel(int $expeditionId, string $channelId, int $userId): array
    {
        /** @var Expedition|null $expedition */
        $expedition = $this->expeditionRepository->find($expeditionId);
        if (!$expedition) {
            throw new \Exception('The expedition {$expeditionId} is not found');
        }

        $user = $this->userRepository->find($userId);

        $items = $this->youtubeService->getAllVideosFromChannel($channelId);

        return $this->reportManager->saveReportsFromYoutubeItems($expedition, $items, $user);
    }
}
