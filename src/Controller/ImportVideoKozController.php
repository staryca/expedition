<?php

declare(strict_types=1);

namespace App\Controller;

use ApiPlatform\Metadata\UrlGeneratorInterface;
use App\Entity\Additional\Artist;
use App\Entity\Additional\FileMarkerAdditional;
use App\Entity\Category;
use App\Entity\Dance;
use App\Entity\District;
use App\Entity\Expedition;
use App\Entity\FileMarker;
use App\Entity\Improvisation;
use App\Entity\Pack;
use App\Entity\Ritual;
use App\Entity\Type\CategoryType;
use App\Entity\Type\GenderType;
use App\Handler\VideoKozHandler;
use App\Repository\CategoryRepository;
use App\Repository\DanceRepository;
use App\Repository\DistrictRepository;
use App\Repository\ExpeditionRepository;
use App\Repository\FileMarkerRepository;
use App\Repository\ImprovisationRepository;
use App\Repository\PackRepository;
use App\Repository\ReportRepository;
use App\Repository\RitualRepository;
use App\Repository\TraditionRepository;
use App\Service\ExpeditionSaveService;
use App\Service\MarkerService;
use App\Service\PlaylistService;
use App\Service\YoutubeService;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Google\Service\Exception;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ImportVideoKozController extends AbstractController
{
    private const int EXPEDITION_ID = 9; // 9
    private const int USER_ID = 6; // 6 - Kozenka
    private const string FILENAME = '../var/data/video_koz/vit.csv';

    public function __construct(
        private readonly VideoKozHandler $videoKozHandler,
        private readonly EntityManagerInterface $entityManager,
        private readonly ExpeditionRepository $expeditionRepository,
        private readonly ReportRepository $reportRepository,
        private readonly FileMarkerRepository $fileMarkerRepository,
        private readonly YoutubeService $youtubeService,
        private readonly CategoryRepository $categoryRepository,
        private readonly DanceRepository $danceRepository,
        private readonly ImprovisationRepository $improvisationRepository,
        private readonly PackRepository $packRepository,
        private readonly DistrictRepository $districtRepository,
        private readonly TraditionRepository $traditionRepository,
        private readonly RitualRepository $ritualRepository,
        private readonly MarkerService $markerService,
        private readonly PlaylistService $playlistService,
        private readonly ExpeditionSaveService $expeditionSaveService,
    ) {
    }

    #[Route('/import/video_koz/check', name: 'app_import_video_koz_check')]
    public function check(): Response
    {
        $files = $this->videoKozHandler->checkFile(self::FILENAME);

        $data = [];
        $data['file'] = self::FILENAME;
        $data['errors_type'] = [];
        $data['errors_location'] = [];
        $data['errors_date'] = [];
        $data['date_notes'] = [];

        $data['errors_numbers'] = [];
        $numbers = [];

        foreach ($files as $file) {
            foreach ($file->videoItems as $videoItem) {
                if (null === $videoItem->category) {
                    $data['errors_type'][] = $videoItem;
                }
                if (null === $videoItem->geoPoint) {
                    $data['errors_location'][] = $videoItem;
                }
                if (null === $videoItem->dateAction && empty($videoItem->dateActionNotes)) {
                    $data['errors_date'][] = $videoItem;
                }
                if (!empty($videoItem->dateActionNotes)) {
                    $data['date_notes'][] = $videoItem->dateActionNotes;
                }

                if ($videoItem->number) {
                    if (isset($numbers[$videoItem->number])) {
                        $data['errors_numbers'][] = $videoItem;
                    } else {
                        $numbers[$videoItem->number] = 1;
                    }
                }
            }
        }

        $informants = $this->videoKozHandler->getInformants($files);
        $data['informants'] = $informants;

        $data['errors_gender'] = [];
        foreach ($informants as $informant) {
            if (GenderType::UNKNOWN === $informant->gender) {
                $data['errors_gender'][] = $informant;
            }
        }

        $organizations = $this->videoKozHandler->getOrganizations($files);
        $data['orgs'] = $organizations;
        $newInformants = [];
        foreach ($organizations as $organization) {
            foreach ($organization->informants as $informant) {
                $newInformants[] = $informant;
            }
        }
        $data['newInformants_must_empty'] = $newInformants;

        $reportsData = $this->videoKozHandler->createReportsData($files, self::USER_ID);
        $data['reports'] = $reportsData;

        $this->videoKozHandler->convertVideoItemsToFileMarkers($files);
        $data['errors_dance'] = [];
        foreach ($files as $file) {
            foreach ($file->markers as $marker) {
                if (CategoryType::DANCE === $marker->category && empty($marker->dance)) {
                    $data['errors_dance'][] = $marker;
                }
            }
        }
        $data['files'] = $files;

        $data['save'] = $this->generateUrl('app_import_video_koz_save', [], UrlGeneratorInterface::ABS_URL);

        $data += $this->expeditionSaveService->getLastIds();

        return $this->render('import/show.json.result.html.twig', [
            'data' => $data,
        ]);
    }

    #[Route('/import/video_koz/save', name: 'app_import_video_koz_save')]
    public function save(): Response
    {
        try {
            $files = $this->videoKozHandler->checkFile(self::FILENAME);
        } catch (\Exception $exception) {
            return new Response($exception->getMessage(), Response::HTTP_NOT_FOUND);
        }

        $reports = $this->videoKozHandler->saveFiles(self::EXPEDITION_ID, $files, self::USER_ID);

        return $this->render('import/show.json.result.html.twig', [
            'data' => $reports,
        ]);
    }

    #[Route('/import/video_koz/list', name: 'app_import_video_koz_list')]
    public function list(): Response
    {
        try {
            $data = $this->videoKozHandler->getYoutubeList(self::EXPEDITION_ID);
        } catch (\Exception $exception) {
            throw $this->createNotFoundException($exception->getMessage());
        }

        $stat = $data[0]['stat'];
        unset($data[0]);

        return $this->render('import_koz/list.html.twig', [
            'stat' => $stat,
            'data' => $data,
        ]);
    }

    private function getExpedition(): Expedition
    {
        /** @var Expedition|null $expedition */
        $expedition = $this->expeditionRepository->find(self::EXPEDITION_ID);
        if (!$expedition) {
            throw $this->createNotFoundException('The expedition does not exist');
        }

        return $expedition;
    }

    #[Route('/import/video_koz/update/publish', name: 'app_import_video_koz_update_publish_date')]
    public function setPublishDate(): Response
    {
        $result = $this->videoKozHandler->setPublishDate(self::EXPEDITION_ID);

        $this->entityManager->flush();

        return $this->render('import/show.json.result.html.twig', [
            'data' => $result,
        ]);
    }

    #[Route('/import/video_koz/update/all', name: 'app_import_video_koz_update_all_items')]
    public function updateAllItems(): Response
    {
        $expedition = $this->getExpedition();

        $markers = $this->fileMarkerRepository->getMarkersWithFullObjects($expedition, false);
        $result = ['message' => 'ok', 'all' => 0, 'videos' => 0, 'no_found' => 0, 'updated' => 0, 'items' => []];
        foreach ($markers as $fileMarker) {
            ++$result['all'];
            $videoId = $fileMarker->getYoutubeCode();
            if (empty($videoId)) {
                continue;
            }

            try {
                $response = $this->youtubeService->updateInYouTube($fileMarker);
            } catch (Exception | \Google\Exception $e) {
                $result['message'] = $e->getMessage();
                break;
            }

            if (is_string($response) || null === $response) {
                if (str_contains($response, 'No videos found.')) {
                    ++$result['no_found'];
                } else {
                    $result['message'] = $response;
                    break;
                }
            } else {
                ++$result['updated'];
            }
            ++$result['videos'];
            $result['items'][$videoId] = $response;
        }

        $this->entityManager->flush();

        return $this->render('import/show.json.result.html.twig', [
            'data' => $result,
        ]);
    }

    #[Route('/import/video_koz/show/all', name: 'app_import_video_koz_show_all_items')]
    public function showAllItems(): Response
    {
        $expedition = $this->getExpedition();

        $markers = $this->fileMarkerRepository->getMarkersForPublish($expedition);
        $result = ['message' => 'ok', 'all' => 0, 'videos' => 0, 'no_found' => 0, 'showed' => 0, 'items' => []];
        foreach ($markers as $fileMarker) {
            $video = $fileMarker->getVideo();
            if ($video) {
                try {
                    $response = $this->youtubeService->showInYouTube($video);
                } catch (Exception | \Google\Exception $e) {
                    $result['message'] = $e->getMessage();
                    break;
                }

                ++$result['videos'];
                if (is_string($response)) {
                    ++$result['no_found'];
                } elseif (null !== $response) {
                    ++$result['showed'];
                }
                $result['items'][$video->getCode()] = $response;
            }
            ++$result['all'];
        }

        $this->entityManager->flush();

        return $this->render('import/show.json.result.html.twig', [
            'data' => $result,
        ]);
    }

    #[Route('/import/video_koz/update/video/{id}', name: 'app_import_video_koz_update_item')]
    public function updateItem(int $id): Response
    {
        /** @var FileMarker|null $fileMarker */
        $fileMarker = $this->fileMarkerRepository->find($id);
        if (!$fileMarker) {
            throw $this->createNotFoundException('The fileMarker does not exist');
        }

        $data = [];
        $data['id'] = $fileMarker->getYoutubeCode();
        try {
            $response = $this->youtubeService->updateInYouTube($fileMarker);
        } catch (Exception | \Google\Exception $e) {
            $data['error'] = $e->getMessage();
        }

        if (isset($response)) {
            if (is_string($response)) {
                $data = ['error' => $response];
            } else {
                $data = get_object_vars($response);
                $data['link'] = $fileMarker->getYoutubeLink();
            }

            $this->entityManager->flush();
        }

        return $this->render('import/show.json.result.html.twig', [
            'data' => $data,
        ]);
    }

    #[Route('/import/video_koz/show/{id}', name: 'app_import_video_koz_show_item')]
    public function showItem(int $id): Response
    {
        /** @var FileMarker|null $fileMarker */
        $fileMarker = $this->fileMarkerRepository->find($id);
        if (!$fileMarker) {
            throw $this->createNotFoundException('The fileMarker does not exist');
        }

        $data = [];
        $data['id'] = $fileMarker->getYoutubeCode();
        try {
            $response = $this->youtubeService->showInYouTube($fileMarker->getVideo());
        } catch (Exception | \Google\Exception $e) {
            $data['error'] = $e->getMessage();
        }

        if (isset($response)) {
            if (is_string($response)) {
                $data = ['error' => $response];
            } else {
                $data = get_object_vars($response);
                $data['link'] = $fileMarker->getYoutubeLink();
            }

            $this->entityManager->flush();
        }

        return $this->render('import/show.json.result.html.twig', [
            'data' => $data,
        ]);
    }

    #[Route('/import/video_koz/scheduled/video/{id}', name: 'app_import_video_koz_scheduled_item')]
    public function scheduledItem(int $id): Response
    {
        /** @var FileMarker|null $fileMarker */
        $fileMarker = $this->fileMarkerRepository->find($id);
        if (!$fileMarker) {
            throw $this->createNotFoundException('The fileMarker does not exist');
        }

        $video = $fileMarker->getVideo();
        if (!$video) {
            throw $this->createNotFoundException('The fileMarker has no video');
        }

        $data = [];
        $data['id'] = $video->getCode();
        try {
            $response = $this->youtubeService->scheduledInYouTube($video);
        } catch (Exception | \Google\Exception $e) {
            $data['error'] = $e->getMessage();
        }

        if (isset($response)) {
            if (is_string($response)) {
                $data = ['error' => $response];
            } else {
                $data = get_object_vars($response);
                $data['link'] = $fileMarker->getYoutubeLink();
            }

            $this->entityManager->flush();
        }

        return $this->render('import/show.json.result.html.twig', [
            'data' => $data,
        ]);
    }

    #[Route('/import/video_koz/playlists', name: 'app_import_video_koz_playlists')]
    public function playlists(): Response
    {
        $expedition = $this->getExpedition();
        $markerGroups = $this->markerService->getGroupedMarkersByExpedition($expedition);

        $data = [];

        // Categories
        $categories = $this->categoryRepository->findAll();
        foreach ($categories as $category) {
            /** @var Category $category */
            if (CategoryType::isSystemType($category->getId()) || !CategoryType::isImportantType($category->getId())) {
                continue;
            }

            $data[] = [
                'id' => $category->getId(),
                'name' => 'C) ' . CategoryType::getManyOrSingleName($category->getId()),
                'count' => isset($markerGroups[$category->getId()]) ? count($markerGroups[$category->getId()]) : 0,
                'actions' => [
                    'app_import_video_koz_category_update' => 'bi-arrow-clockwise',
                ],
                'playlist' => $category->getPlaylist(),
            ];
        }

        // Dances
        $danceMarkers = $markerGroups[CategoryType::DANCE] ?? [];
        $counts = [];
        foreach ($danceMarkers as $marker) {
            $dance = $marker->getAdditionalDance();
            if (!empty($dance)) {
                $counts[$dance] = isset($counts[$dance]) ? $counts[$dance] + 1 : 1;
            }
        }

        $dances = $this->danceRepository->findAll();
        foreach ($dances as $dance) {
            $count = $counts[$dance->getName()] ?? 0;
            /** @var Dance $dance */
            if ($count === 0) {
                continue;
            }

            $data[] = [
                'id' => $dance->getId(),
                'name' => 'D) ' . CategoryType::getSingleName(CategoryType::DANCE) . ' ' . $dance->getName(),
                'count' => $count,
                'actions' => [
                    'app_import_video_koz_dance_update' => 'bi-arrow-clockwise',
                ],
                'playlist' => $dance->getPlaylist(),
            ];
            unset($counts[$dance->getName()]);
        }
        foreach ($counts as $name => $count) {
            $data[] = [
                'id' => '<i class="bi bi-exclamation-triangle"></i>',
                'name' => 'DE) ' . CategoryType::getSingleName(CategoryType::DANCE) . ' ' . $name,
                'count' => $count,
                'actions' => [],
                'playlist' => '',
            ];
        }

        // Improvisations
        $counts = [];
        foreach ($danceMarkers as $marker) {
            $improvisation = $marker->getAdditionalImprovisation();
            if (!empty($improvisation)) {
                $counts[$improvisation] = isset($counts[$improvisation]) ? $counts[$improvisation] + 1 : 1;
            }
        }

        $improvisations = $this->improvisationRepository->findAll();
        foreach ($improvisations as $improvisation) {
            /** @var Improvisation $improvisation */
            $count = $counts[$improvisation->getName()] ?? 0;

            $data[] = [
                'id' => $improvisation->getId(),
                'name' => 'I) ' . CategoryType::getSingleName(CategoryType::DANCE) . ' ' . $improvisation->getName(),
                'count' => $count,
                'actions' => [
                    'app_import_video_koz_improvisation_update' => 'bi-arrow-clockwise',
                ],
                'playlist' => $improvisation->getPlaylist(),
            ];
            unset($counts[$improvisation->getName()]);
        }
        foreach ($counts as $name => $count) {
            $data[] = [
                'id' => '<i class="bi bi-exclamation-triangle"></i>',
                'name' => 'IE) ' . CategoryType::getSingleName(CategoryType::DANCE) . ' ' . $name,
                'count' => $count,
                'actions' => [],
                'playlist' => '',
            ];
        }

        // Packs
        $counts = [];
        $countsChildren = 0;
        foreach ($markerGroups as $category => $markers) {
            foreach ($markers as $marker) {
                $additional = $marker->getAdditional();
                $danceType = $marker->getAdditionalPack();
                if (!empty($danceType) && CategoryType::DANCE === $category) {
                    $counts[$danceType] = isset($counts[$danceType]) ? $counts[$danceType] + 1 : 1;
                }

                $children = $additional[FileMarkerAdditional::SOURCE] ?? null;
                if (Artist::isChildren($children)) {
                    ++$countsChildren;
                }
            }
        }

        $packs = $this->packRepository->findAll();
        foreach ($packs as $pack) {
            /** @var Pack $pack */
            $count = $counts[$pack->getName()] ?? 0;
            if (0 === $count) {
                continue;
            }

            $data[] = [
                'id' => $pack->getId(),
                'name' => 'T) ' . CategoryType::getSingleName(CategoryType::DANCE) . ' ' . $pack->getName(),
                'count' => $count,
                'actions' => [
                    'app_import_video_koz_pack_update' => 'bi-arrow-clockwise',
                ],
                'playlist' => $pack->getPlaylist(),
            ];
            unset($counts[$pack->getName()]);
        }
        foreach ($counts as $name => $count) {
            $data[] = [
                'id' => '<i class="bi bi-exclamation-triangle"></i>',
                'name' => 'TE) ' . CategoryType::getSingleName(CategoryType::DANCE) . ' ' . $name,
                'count' => $count,
                'actions' => [],
                'playlist' => '',
            ];
        }

        // Districts
        $counts = [];
        $showns = [];
        foreach ($expedition->getReports() as $report) {
            if (null === $report->getGeoPoint() || empty($report->getGeoPoint()->getDistrict())) {
                continue;
            }

            $district = $report->getGeoPoint()->getDistrict();
            $count = 0;
            $shown = 0;
            foreach ($report->getBlocks() as $block) {
                $count += $block->getFileMarkers()->count();
                foreach ($block->getFileMarkers() as $fileMarker) {
                    if ($fileMarker->getVideo()?->getPublishAt()?->isPast()) {
                        ++$shown;
                    }
                }
            }
            $counts[$district] = isset($counts[$district]) ? $counts[$district] + $count : $count;
            $showns[$district] = isset($showns[$district]) ? $showns[$district] + $shown : $shown;
        }

        $districts = $this->districtRepository->findAll();
        foreach ($districts as $district) {
            /** @var District $district */
            if (null === $district->getPlaylist() && !isset($counts[$district->getName()])) {
                continue;
            }

            $count = $counts[$district->getName()] ?? 0;
            $shown = $showns[$district->getName()] ?? 0;
            $data[] = [
                'id' => $district->getId(),
                'name' => 'G) ' . $district->getName(),
                'count' => $shown . '/' . $count,
                'actions' => [
                    'app_import_video_koz_district_update' => 'bi-arrow-clockwise',
                ],
                'playlist' => $district->getPlaylist(),
            ];
        }

        // Rituals
        $counts = [];
        foreach ($markerGroups as $markers) {
            foreach ($markers as $marker) {
                if ($marker->getRitual()) {
                    $id = $marker->getRitual()->getId();
                    $counts[$id] = isset($counts[$id]) ? $counts[$id] + 1 : 1;
                }
            }
        }

        $rituals = $this->ritualRepository->findAll();
        foreach ($rituals as $ritual) {
            /** @var Ritual $ritual */
            if (!isset($counts[$ritual->getId()])) {
                continue;
            }

            $data[] = [
                'id' => $ritual->getId(),
                'name' => 'R) ' . $ritual->getName(),
                'count' => $counts[$ritual->getId()],
                'actions' => [
                    'app_import_video_koz_ritual_update' => 'bi-arrow-clockwise',
                ],
                'playlist' => $ritual->getPlaylist(),
            ];
            unset($counts[$ritual->getId()]);
        }

        // Children
        $data[] = [
            'id' => '0',
            'name' => 'S) ' . Artist::CHILDREN_NAME,
            'count' => $countsChildren,
            'actions' => [
                'app_import_video_koz_children_update' => 'bi-arrow-clockwise',
            ],
            'playlist' => Artist::CHILDREN_PLAYLIST,
        ];

        foreach ($data as $key => $playlist) {
            if (!empty($playlist['playlist'])) {
                $link = YoutubeService::getPlaylistLink($playlist['playlist']);
                $data[$key]['playlist'] .= ' <a href="' . $link . '">глядзець</a>';
            }
        }

        return $this->render('import/show.table.result.html.twig', [
            'headers' => ['ID', 'Name', 'Count', 'Actions', 'Playlist on Youtube'],
            'data' => $data,
        ]);
    }

    #[Route('/import/video_koz/update/playlists', name: 'app_import_video_koz_update_all_playlists')]
    public function updatePlaylists(): Response
    {
        $expedition = $this->getExpedition();

        $data = [];
        $data['amount'] = 0;
        $data['in_playlist'] = 0;
        $data['deleted_from_playlist'] = 0;
        $data['added_to_playlist'] = 0;

        $categories = $this->categoryRepository->findAll();
        foreach ($categories as $category) {
            /** @var Category $category */
            if (
                CategoryType::isSystemType($category->getId())
                || !CategoryType::isImportantType($category->getId())
                || empty($category->getPlaylist())
            ) {
                continue;
            }

            $result = $this->updateCategoryItem($expedition, $category);
            $this->updateResults($data, $result);
        }

        $dances = $this->danceRepository->findAll();
        foreach ($dances as $dance) {
            /** @var Dance $dance */
            if (empty($dance->getPlaylist())) {
                continue;
            }

            $result = $this->updateDanceItem($expedition, $dance);
            $this->updateResults($data, $result);
        }

        $improvisations = $this->improvisationRepository->findAll();
        foreach ($improvisations as $improvisation) {
            /** @var Improvisation $improvisation */
            if (empty($improvisation->getPlaylist())) {
                continue;
            }

            $result = $this->updateImprovisationItem($expedition, $improvisation);
            $this->updateResults($data, $result);
        }

        $packs = $this->packRepository->findAll();
        foreach ($packs as $pack) {
            /** @var Pack $pack */
            if (empty($pack->getPlaylist())) {
                continue;
            }

            $result = $this->updatePackItem($expedition, $pack);
            $this->updateResults($data, $result);
        }

        $districts = $this->districtRepository->findAll();
        foreach ($districts as $district) {
            /** @var District $district */
            if (empty($district->getPlaylist())) {
                continue;
            }

            $result = $this->updateDistrictItem($expedition, $district);
            $this->updateResults($data, $result);
        }

        $rituals = $this->ritualRepository->findAll();
        foreach ($rituals as $ritual) {
            /** @var Ritual $ritual */
            if (empty($ritual->getPlaylist())) {
                continue;
            }

            $result = $this->updateRitualItem($expedition, $ritual);
            $this->updateResults($data, $result);
        }

        $result = $this->updateChildrenItem($expedition);
        $this->updateResults($data, $result);

        return $this->render('import/show.json.result.html.twig', [
            'data' => $data,
        ]);
    }

    private function updateResults(array &$total, array $result): void
    {
        $total['amount'] += $result['amount'];
        $total['in_playlist'] += $result['in_playlist'];
        $total['deleted_from_playlist'] += $result['deleted_from_playlist'];
        $total['added_to_playlist'] += $result['added_to_playlist'];

        if (isset($result['error'])) {
            $total['error'] = $result['error'];
        }
        if (isset($result['error_video'])) {
            $total['error_video'] = $result['error_video'];
        }
        if (isset($result['error_marker'])) {
            $total['error_marker'] = $result['error_marker'];
        }
        if (isset($result['error_playlist'])) {
            $total['error_playlist'] = $result['error_playlist'];
        }
    }

    #[Route('/import/video_koz/category/{id}', name: 'app_import_video_koz_category_update')]
    public function categoryUpdate(int $id): Response
    {
        $expedition = $this->getExpedition();

        $category = $this->categoryRepository->find($id);
        if (!$category) {
            throw $this->createNotFoundException('Category not found');
        }

        $data = $this->updateCategoryItem($expedition, $category);

        return $this->render('import/show.json.result.html.twig', [
            'data' => $data,
        ]);
    }

    private function updateCategoryItem(Expedition $expedition, Category $category): array
    {
        $markers = $this->fileMarkerRepository->getMarkersByExpedition($expedition, $category->getId(), Carbon::now());
        $playlist = $category->getPlaylist();

        return $this->youtubeService->addMarkersInPlaylist($playlist, $markers);
    }

    #[Route('/import/video_koz/dance/{id}', name: 'app_import_video_koz_dance_update')]
    public function danceUpdate(int $id): Response
    {
        $expedition = $this->getExpedition();

        $dance = $this->danceRepository->find($id);
        if (!$dance) {
            throw $this->createNotFoundException('Dance not found');
        }

        $data = $this->updateDanceItem($expedition, $dance);

        return $this->render('import/show.json.result.html.twig', [
            'data' => $data,
        ]);
    }

    private function updateDanceItem(Expedition $expedition, Dance $dance): array
    {
        $markers = $this->fileMarkerRepository->getMarkersByExpedition($expedition, CategoryType::DANCE, Carbon::now());
        foreach ($markers as $key => $marker) {
            if ($marker->getAdditionalDance() !== $dance->getName()) {
                unset($markers[$key]);
            }
        }
        $playlist = $dance->getPlaylist();

        return $this->youtubeService->addMarkersInPlaylist($playlist, $markers);
    }

    #[Route('/import/video_koz/improvisation/{id}', name: 'app_import_video_koz_improvisation_update')]
    public function improvisationUpdate(int $id): Response
    {
        $expedition = $this->getExpedition();

        $improvisation = $this->improvisationRepository->find($id);
        if (!$improvisation) {
            throw $this->createNotFoundException('Improvisation not found');
        }

        $data = $this->updateImprovisationItem($expedition, $improvisation);

        return $this->render('import/show.json.result.html.twig', [
            'data' => $data,
        ]);
    }

    private function updateImprovisationItem(Expedition $expedition, Improvisation $improvisation): array
    {
        $markers = $this->fileMarkerRepository->getMarkersByExpedition($expedition, CategoryType::DANCE, Carbon::now());
        foreach ($markers as $key => $marker) {
            if ($marker->getAdditionalImprovisation() !== $improvisation->getName()) {
                unset($markers[$key]);
            }
        }
        $playlist = $improvisation->getPlaylist();

        return $this->youtubeService->addMarkersInPlaylist($playlist, $markers);
    }

    #[Route('/import/video_koz/pack/{id}', name: 'app_import_video_koz_pack_update')]
    public function packUpdate(int $id): Response
    {
        $expedition = $this->getExpedition();

        $pack = $this->packRepository->find($id);
        if (!$pack) {
            throw $this->createNotFoundException('Pack not found');
        }

        $data = $this->updatePackItem($expedition, $pack);

        return $this->render('import/show.json.result.html.twig', [
            'data' => $data,
        ]);
    }

    private function updatePackItem(Expedition $expedition, Pack $pack): array
    {
        $markers = $this->fileMarkerRepository->getMarkersByExpedition($expedition, CategoryType::DANCE, Carbon::now());
        foreach ($markers as $key => $marker) {
            if ($marker->getAdditionalPack() !== $pack->getName()) {
                unset($markers[$key]);
            }
        }
        $playlist = $pack->getPlaylist();

        return $this->youtubeService->addMarkersInPlaylist($playlist, $markers);
    }

    #[Route('/import/video_koz/ritual/{id}', name: 'app_import_video_koz_ritual_update')]
    public function ritualUpdate(int $id): Response
    {
        $expedition = $this->getExpedition();

        $ritual = $this->ritualRepository->find($id);
        if (!$ritual) {
            throw $this->createNotFoundException('Ritual not found');
        }

        $data = $this->updateRitualItem($expedition, $ritual);

        return $this->render('import/show.json.result.html.twig', [
            'data' => $data,
        ]);
    }

    private function updateRitualItem(Expedition $expedition, Ritual $ritual): array
    {
        $markers = $this->fileMarkerRepository->getMarkersByExpedition($expedition, null, Carbon::now());
        foreach ($markers as $key => $marker) {
            if (!$marker->getRitual() || $marker->getRitual()->getId() !== $ritual->getId()) {
                unset($markers[$key]);
            }
        }
        $playlist = $ritual->getPlaylist();

        return $this->youtubeService->addMarkersInPlaylist($playlist, $markers);
    }

    #[Route('/import/video_koz/district/{id}', name: 'app_import_video_koz_district_update')]
    public function districtUpdate(int $id): Response
    {
        $expedition = $this->getExpedition();

        $district = $this->districtRepository->find($id);
        if (!$district) {
            throw $this->createNotFoundException('District not found');
        }

        $data = $this->updateDistrictItem($expedition, $district);

        return $this->render('import/show.json.result.html.twig', [
            'data' => $data,
        ]);
    }

    private function updateDistrictItem(Expedition $expedition, District $district): array
    {
        $markers = [];
        foreach ($expedition->getReports() as $report) {
            if (!$report->getGeoPoint() || $report->getGeoPoint()->getDistrict() !== $district->getName()) {
                continue;
            }

            foreach ($report->getBlocks() as $block) {
                $markers = [
                    ...$markers,
                    ...$block->getFileMarkers(),
                ];
            }
        }
        foreach ($markers as $key => $marker) {
            /** @var FileMarker $marker */
            $publishAt = $marker->getVideo()?->getPublishAt();
            if ($publishAt && Carbon::now()->isBefore($publishAt)) {
                unset($markers[$key]);
            }
        }
        $playlist = $district->getPlaylist();

        return $this->youtubeService->addMarkersInPlaylist($playlist, $markers);
    }

    #[Route('/import/video_koz/children/{id}', name: 'app_import_video_koz_children_update')]
    public function childrenUpdate(): Response
    {
        $expedition = $this->getExpedition();

        $data = $this->updateChildrenItem($expedition);

        return $this->render('import/show.json.result.html.twig', [
            'data' => $data,
        ]);
    }

    private function updateChildrenItem(Expedition $expedition): array
    {
        $markers = $this->fileMarkerRepository->getMarkersByExpedition($expedition, null, Carbon::now());
        foreach ($markers as $key => $marker) {
            $additional = $marker->getAdditional();
            $children = $additional[FileMarkerAdditional::SOURCE] ?? null;
            if (!Artist::isChildren($children)) {
                unset($markers[$key]);
            }
        }
        $playlist = Artist::CHILDREN_PLAYLIST;

        return $this->youtubeService->addMarkersInPlaylist($playlist, $markers);
    }
}
