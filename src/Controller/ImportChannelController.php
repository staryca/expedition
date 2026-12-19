<?php

declare(strict_types=1);

namespace App\Controller;

use App\Handler\YoutubeHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ImportChannelController extends AbstractController
{
    private const int EXPEDITION_ID = 860;
    private const string CHANNEL_ID = 'UCL8LCT1OhDBWghw942NFcGQ';
    private const int USER_ID = 6; // 6 - Kozenka

    public function __construct(
        private readonly YoutubeHandler $youtubeHandler,
    ) {
    }

    #[Route('/import/channel/list', name: 'app_import_channel_list')]
    public function list(): Response
    {
        $items = $this->youtubeHandler->getAllVideosFromChannel(self::EXPEDITION_ID, self::CHANNEL_ID, self::USER_ID);

        $data['items'] = $items;

        return $this->render('import/show.json.result.html.twig', [
            'data' => $data,
        ]);
    }
}
