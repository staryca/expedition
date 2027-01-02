<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\YoutubeItemDto;
use App\Entity\Additional\FileMarkerAdditional;
use App\Entity\File;
use App\Entity\FileMarker;
use App\Entity\Informant;
use App\Entity\Type\CategoryType;
use App\Entity\Type\FileStatus;
use App\Helper\TextHelper;
use App\Repository\FileMarkerRepository;
use App\Repository\UserRepository;
use Carbon\Carbon;
use Google\Client;
use Google\Service\Exception;
use Google\Service\YouTube;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function Symfony\Component\String\u;

class YoutubeService
{
    private const string LANG_BE = 'be';
    public const int MAX_LENGTH_TITLE = 100;
    public const int MAX_LENGTH_DESCRIPTION = 5000;
    private const int SHORTENER_TRUNCATE = 3;
    private const int YEAR_START_KOZENKA = 1998; // todo: move to parser

    /**
     * Only from 1 expedition!
     */
    private bool $isSetMarkers = false;
    /** @var array<FileMarker>|null */
    private ?array $markersByPlace = null;
    /** @var array<FileMarker>|null */
    private ?array $markersByType = null;

    public function __construct(
        private readonly string $googleCredentials,
        private readonly TextHelper $textHelper,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly RequestStack $requestStack,
        private readonly FileMarkerRepository $fileMarkerRepository,
    ) {
    }

    public function getTitle(FileMarker $fileMarker, bool $withStress = true, int $shortener = 0): string
    {
        $localName = $fileMarker->getAdditionalLocalName();
        $baseName = $fileMarker->getAdditionalDance();
        $improvisation = $fileMarker->getAdditionalImprovisation();
        if (FileMarkerAdditional::IMPROVISATION_REGULATED === $improvisation) {
            $improvisation = ''; // Do not show 'рэгламентаваны' in title
        }
        $danceType = $fileMarker->getAdditionalPack();
        $ritual = $fileMarker->getRitual();
        $dateActionNotes = $fileMarker->getAdditionalValue(FileMarkerAdditional::DATE_ACTION_NOTES);

        $parts = [];

        // last shortener: show the part of local name only
        if ($shortener >= self::SHORTENER_TRUNCATE && mb_strlen($localName) < $shortener - 10) {
            return $localName;
        }

        // 3rd shortener: truncate the local name
        $part = $shortener < self::SHORTENER_TRUNCATE
            ? $localName
            : u($localName)->truncate(mb_strlen($localName) - $shortener + self::SHORTENER_TRUNCATE - 1, '...', false)
        ;
        $localNameText = str_replace(' ', '', mb_strtolower($localName));
        $baseNameText = str_replace(' ', '', mb_strtolower($baseName));
        // 1st shortener: hide the base name
        $part .= empty($baseName) || str_contains($localNameText, $baseNameText) || $shortener >= 1
                || FileMarkerAdditional::IMPROVISATION_MIKITA_CASE === $improvisation || mb_strlen($localName) > 20
            ? ''
            : ' (' . $baseName . ') ';
        if (!empty($part)) {
            $parts[] = $part;
        }

        if ($fileMarker->isCategoryDance() || $fileMarker->isCategoryQuadrille()) {
            $danceTypeOneWord = ' ' !== mb_substr($danceType, 1, 1) && ' ' !== mb_substr($danceType, 2, 1);
            $texts = [];
            if (FileMarkerAdditional::IMPROVISATION_VALUE === $improvisation) {
                $texts[] = $fileMarker->isCategoryQuadrille() ? mb_substr($improvisation, 0, -1) . 'ая' : $improvisation;
            }
            if ('' !== $danceType && $danceTypeOneWord) {
                $texts[] = $danceType;
            }
            $texts[] = mb_strtolower($fileMarker->getCategoryName());
            if (!$danceTypeOneWord) {
                $texts[] = $danceType;
            }
            if (FileMarkerAdditional::IMPROVISATION_MIKITA_CASE === $improvisation && 'Мікіта' !== $localName) {
                $texts[] = FileMarkerAdditional::IMPROVISATION_MIKITA_CASE;
            }
            if (FileMarkerAdditional::IMPROVISATION_MIKITA_CASE !== $improvisation && FileMarkerAdditional::IMPROVISATION_VALUE !== $improvisation && !empty($improvisation)) {
                $texts[] = $improvisation;
            }
            $text = implode(' ', $texts);
            $parts[] = mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
        } elseif ($fileMarker->isCategoryNotOther()) {
            $categoryName = $fileMarker->getCategoryName();
            $nameHasType = !empty($localName) && !empty($categoryName) && str_contains(mb_strtolower($localName), mb_strtolower($categoryName));
            if (!$nameHasType) {
                $parts[] = $categoryName;
            }
        }

        // 2nd shortener: hide the ritual
        if ($ritual && $shortener < 2) {
            $parts[] = $ritual->getName();
        }

        $report = $fileMarker->getReport();
        $date = !empty($dateActionNotes)
            ? $dateActionNotes
            : (empty($report->getDateActionYear()) ? '' : $report->getDateActionYear() . ' г.');
        if (!empty($date)) {
            $parts[] = $date;
        }

        $geoPoint = $report->getGeoPoint();
        $parts[] = null !== $geoPoint ? $geoPoint->getName() . ', ' . $geoPoint->getDistrict() : $report->getGeoNotes();

        $title = implode(' / ', $parts);

        $title = trim(preg_replace('!\s+!', ' ', $title));

        if (!$withStress) {
            $title = TextHelper::replaceLetters($title);
        }

        if (mb_strlen($title) > self::MAX_LENGTH_TITLE) {
            $step = $shortener < self::SHORTENER_TRUNCATE ? 1 : mb_strlen($title) - self::MAX_LENGTH_TITLE;

            return $this->getTitle($fileMarker, $withStress, $shortener + $step);
        }

        return $title;
    }

    public function getDescription(FileMarker $fileMarker, bool $isFull = true): string
    {
        $localName = $fileMarker->getAdditionalLocalName();
        $baseName = $fileMarker->getAdditionalDance();
        $dateActionNotes = $fileMarker->getAdditionalValue(FileMarkerAdditional::DATE_ACTION_NOTES);
        $tmkb = $fileMarker->getAdditionalValue(FileMarkerAdditional::TMKB);
        $ritual = $fileMarker->getRitual();

        $parts = [];

        $markerDescription = $this->getMarkerDescription($fileMarker);
        if (!empty($markerDescription)) {
            $parts[] = $markerDescription . '.';
        }

        $notes = $fileMarker->getNotes();
        if (!empty($notes)) {
            $parts[] = $notes;
        }

        $part = '';
        // Date
        $year = $fileMarker->getReport()->getDateActionYear();
        $date = !empty($dateActionNotes)
            ? $dateActionNotes
            : (empty($year) ? '' : $year . ' годзе.');
        if (!empty($date)) {
            $byKoz = CategoryType::FILM !== $fileMarker->getCategory() && ($year > self::YEAR_START_KOZENKA || null === $year);
            if ($byKoz) {
                $hasKoz = false;
                $userReports = $fileMarker->getReport()->getUserReports();
                foreach ($userReports as $userReport) {
                    if (UserRepository::USER_KOZENKA_ID === $userReport->getParticipant()->getId()) {
                        $hasKoz = true;
                        break;
                    }
                }
                $byKoz = $hasKoz;
            }

            $part .= $byKoz
                ? 'Відэа запісана Козенкам М.А. у ' . $date
                : 'Відэа запісана ў ' . $date;
        }

        // Location
        $geoPoint = $fileMarker->getReport()->getGeoPoint();
        if (null !== $geoPoint) {
            if (!empty($part)) {
                $part .= '<br>';
            }
            $texts = [
                TextHelper::letterToUpper($geoPoint->getPrefixBe()) . ' ' . $geoPoint->getNameWordStressOrName(),
            ];
            if ($geoPoint->getShortSubdistrict()) {
                $texts[] = $geoPoint->getShortSubdistrict();
            }
            $texts[] = $geoPoint->getDistrict();
            $texts[] = $geoPoint->getRegion();

            $part .= implode(', ', $texts) . '.';
        } else {
            $geoNotes = $fileMarker->getReport()->getGeoNotes();
            if (!empty($geoNotes)) {
                if (!empty($part)) {
                    $part .= '<br>';
                }
                $part .= $geoNotes . '.';
            }
        }
        if (!empty($part)) {
            $parts[] = $part;
        }

        $partPersons = [];
        $organization = $fileMarker->getReportBlock()?->getOrganization();
        if ($organization) {
            $partPersons[] = $organization->getName() . '.';
        }

        $informants = $fileMarker->getReportBlock()->getInformantsWithoutMusicians();
        $persons = [];
        foreach ($informants as $informant) {
            $yearsLife = $informant->getLifeYears();
            $persons[] = $informant->getFirstName()
                . (null !== $yearsLife ? ', ' . $yearsLife : '')
                . (!empty($informant->getNotes()) ? ' (' . $informant->getNotes() . ')' : '');
        }
        if (!empty($persons)) {
            $andOthers = $fileMarker->getAdditionalValue(FileMarkerAdditional::AND_OTHERS);
            $isMany = count($persons) > 1 || (int) $andOthers > 0;
            $text = ($fileMarker->isCategoryStory() ? 'Расказва' : 'Выконва') . ($isMany ? 'юць' : 'е');
            $personText = implode('; ', $persons);
            if ((int) $andOthers > 0) {
                $personText .= ' і іншыя';
            }
            $warning = '';

            // For debug of informants list
            //            $personTextOrigin = trim($fileMarker->getAdditionalValue(FileMarkerAdditional::INFORMANTS_TEXT), '.');
            //            $warning = mb_strlen($personTextOrigin) > (mb_strlen($personText) + 2)
            //                ? '<br><i class="bi bi-exclamation-diamond-fill text-danger"></i>Origin:' . (mb_strlen($personTextOrigin) - mb_strlen($personText)) . ':: ' . $personTextOrigin
            //                : '';

            $partPersons[] = $text . ': ' . trim($personText, '.') . '.' . $warning;
        }

        // Musicians
        $informants = $fileMarker->getReportBlock()->getMusicians();
        $persons = [];
        foreach ($informants as $informant) {
            /** @var Informant $informant */
            $yearsLife = $informant->getLifeYears();
            $persons[] = $informant->getFirstName()
                . (null !== $yearsLife ? ', ' . $yearsLife : '')
                . (!empty($informant->getNotes()) ? ' (' . $informant->getNotes() . ')' : '');
        }
        if (!empty($persons)) {
            $partPersons[] = 'Музы́к' . (count($persons) === 1 ? 'а' : 'і') . ': ' . implode('; ', $persons) . '.';
        }
        if (!empty($partPersons)) {
            $parts[] = implode('<br>', $partPersons);
        }

        $texts = $fileMarker->getDecoding();
        if (!empty($texts)) {
            $parts[] = ($fileMarker->isCategoryDance() ? 'Прыпеўкі:' : 'Словы:')
                . (str_contains($texts, "\n") ? '<br>' : ' ')
                . str_replace("\n", '<br>', $texts);
        }

        $category = $fileMarker->getCategory();
        $categoryName = CategoryType::getSingleName($category);
        $categoryNameMany = CategoryType::getManyOrSingleName($category);

        $tags = [];
        $textLocal = false !== mb_stripos($localName, $categoryName) ? $localName : $categoryName . ' ' . $localName;
        [$textLocal] = TextHelper::getNotes($textLocal);
        $tagLocal = $this->textHelper->getTagFormat($textLocal);
        $tagBase = $this->textHelper->getTagFormat(
            false !== mb_stripos($baseName, $categoryName) ? $baseName : $categoryName . ' ' . $baseName
        );
        if (
            !empty($localName)
            && mb_strtolower($tagBase) !== mb_strtolower($tagLocal)
            && substr_count($localName, ' ') <= 3
            && !$fileMarker->isCategoryStory()
            && !str_contains($localName, "'")
        ) {
            $tags[] = '#' . $tagLocal;
        }
        if (!empty($baseName) && substr_count($baseName, ' ') <= 3) {
            $tags[] = '#' . $tagBase;
        }
        if ($ritual) {
            $tags[] = '#' . $this->textHelper->getTagFormat($ritual->getName());
        }
        if (null !== $geoPoint) {
            $tags[] = '#' . $this->textHelper->getTagFormat($geoPoint->getPrefixBe() . ' ' . $geoPoint->getName());
            $tags[] = '#' . $this->textHelper->getTagFormat($geoPoint->getDistrict(), true);
            $tags[] = '#' . $this->textHelper->getTagFormat($geoPoint->getRegion(), true);
        }
        if (CategoryType::DANCE_MOVEMENTS !== $fileMarker->getCategory()) {
            $tags[] = '#' . $this->textHelper->getTagFormat($categoryNameMany . ' беларусаў');
        }
        if ($isFull) {
            $parts[] = implode(' ', $tags);
        }

        if (!empty($tmkb)) {
            $parts[] = $tmkb;
        }

        $notes = 'Архіў Міколы Аляксеевіча Козенкі – гэта этнаграфічныя відэазапісы, зробленыя з 1980-х па 2010-я гады па ўсёй Беларусі. Калекцыя рознабакова прадстаўляе традыцыйную культуру: у найбольшай ступені танец, а таксама песні, абрады, гульні, карагоды.';
        $notes .= '<br><br>';
        $notes .= 'Праект па апрацоўцы архіва – некамерцыйная валанцёрская ініцыятыва.';
        $notes .= '<br><br>';
        $notes .= 'Калі ласка, будзьце тактоўныя і ўважлівыя пры стварэнні допісаў да відэа. Дапамажыце дапоўніць інфармацыю, падзяліцеся дадатковымі звесткамі пра людзей, калі вы іх ведаеце. Публікацыя паведамленняў, якія парушаюць закон, змяшчаюць пагрозы, абразы, непрыстойнасці, не дапускаецца.';
        if ($isFull) {
            $parts[] = $notes;
        }

        if (!$this->isSetMarkers) {
            $markers = $this->fileMarkerRepository->getMarkersWithFullObjects(
                $fileMarker->getReport()->getExpedition()
            );
            $this->createLinks($markers);
            $this->isSetMarkers = true;
        }
        $descriptionLinks = [];

        // Other YouTube link by place
        $linkKey = $fileMarker->getReport()->getMiddleGeoPlace();
        $linkPlaceMarker = isset($this->markersByPlace[$linkKey])
            ? self::getRandomMarker(
                $this->markersByPlace[$linkKey],
                [$fileMarker->getId()],
                $fileMarker->getFile()->getPublishAt()
            )
            : null;
        if ($linkPlaceMarker && !empty($linkPlaceMarker->getFile()->getUrl())) {
            $descriptionLink = $linkPlaceMarker->getAdditionalLocalNameWithCategory();
            $descriptionLink .= ' адсюль жа (' . $linkPlaceMarker->getReport()->getShortGeoPlace(true) . ')';
            $descriptionLink .= ': ' . $linkPlaceMarker->getFile()->getUrl();
            $descriptionLinks[] = $descriptionLink;
        }

        // Other YouTube link by type
        $linkKey = self::getLinkKey($fileMarker);
        $linkTypeMarker = isset($this->markersByType[$linkKey])
            ? self::getRandomMarker(
                $this->markersByType[$linkKey],
                [$fileMarker->getId(), $linkPlaceMarker?->getId()],
                $fileMarker->getFile()->getPublishAt()
            )
            : null;
        if ($linkTypeMarker && !empty($linkTypeMarker->getFile()->getUrl())) {
            $descriptionLink = $linkTypeMarker->getAdditionalLocalNameWithCategory();
            if ($linkTypeMarker->getReport()->getId() !== $fileMarker->getReport()->getId()) {
                $descriptionLink .= ', ' . $linkTypeMarker->getReport()->getMiddleGeoPlace(false);
            }
            $descriptionLink .= ': ' . $linkTypeMarker->getFile()->getUrl();
            $descriptionLinks[] = $descriptionLink;
        }
        if (!empty($descriptionLinks) && $isFull) {
            $parts[] = 'Глядзіце яшчэ:<br>' . implode('<br>', $descriptionLinks);
        }

        $tags = CategoryType::getTags($fileMarker->getCategory());
        if (!empty($tags) && $isFull) {
            $parts[] = implode(' ', $tags);
        }

        return implode('<br><br>', $parts);
    }

    public function fixDescription(string $description): string
    {
        $description = str_replace(['<br>', '<', '>'], ["\n", '{', '}'], $description);

        return mb_substr($description, 0, 5000);
    }

    /**
     * @throws \Google\Exception
     */
    public function getGoogleClient(): Client
    {
        $client = new Client();
        $client->setApplicationName('Ethno-app');

        $client->setScopes([
            'https://www.googleapis.com/auth/youtube.readonly',
            'https://www.googleapis.com/auth/youtube.force-ssl',
        ]);
        $client->setAuthConfig($this->googleCredentials);

        $redirect_uri = $this->urlGenerator->generate('user_profile', [], UrlGeneratorInterface::ABSOLUTE_URL);
        $client->setRedirectUri($redirect_uri);

        return $client;
    }

    /**
     * @throws \Google\Exception
     */
    public function getYoutubeService(): YouTube
    {
        $client = $this->getGoogleClient();

        $token = $this->requestStack->getSession()->get('access_token');
        $client->setAccessToken($token);

        return new YouTube($client);
    }

    /**
     * @throws Exception
     * @throws \Google\Exception
     */
    public function updateInYouTube(FileMarker $fileMarker): mixed
    {
        $youtube = $this->getYoutubeService();

        $file = $fileMarker->getFile();
        if (!$file->isYoutube()) {
            return 'No video item';
        }

        $listResponse = $youtube->videos->listVideos('snippet', ['id' => $file->getName()]);
        if (null === $listResponse) {
            return null;
        }
        if (0 === count($listResponse->getItems())) {
            return 'No videos found. Check out the list of available videos.';
        }
        $videoItem = $listResponse->getItems()[0];
        $snippet = $videoItem->getSnippet();

        $title = $this->getTitle($fileMarker, false);
        $snippet->setTitle($title);
        $snippet->setDefaultAudioLanguage(self::LANG_BE);

        $description = $this->getDescription($fileMarker);
        $snippet->setDescription($this->fixDescription($description));

        $result = $youtube->videos->update('snippet', $videoItem);

        if (!is_string($result)) {
            $file->setUpdated(true);
        }

        return $result;
    }

    /**
     * @throws Exception
     * @throws \Google\Exception
     */
    public function scheduledInYouTube(File $file): mixed
    {
        $youtube = $this->getYoutubeService();

        $videoId = $file->getName();
        $listResponse = $youtube->videos->listVideos('status', ['id' => $videoId]);
        if (null === $listResponse) {
            return null;
        }
        if (0 === count($listResponse->getItems())) {
            return 'No videos found. Check out the list of available videos.';
        }

        $videoItem = $listResponse->getItems()[0];
        $status = $videoItem->getStatus();
        $publishAt = $file->getPublishAt();
        $status->setPublishAt($publishAt?->addHours(3)->format('Y-m-d\TH:i:s.v\Z'));
        $status->setPrivacyStatus($publishAt ? 'private' : 'unlisted');

        $result = $youtube->videos->update('status', $videoItem);

        if (!is_string($result)) {
            $file->setScheduled(true);
            $file->setStatus(FileStatus::PUBLISHED);
        }

        return $result;
    }

    /**
     * @throws Exception
     * @throws \Google\Exception
     */
    public function showInYouTube(File $file): mixed
    {
        if (!$file->isYoutube()) {
            return 'File is not a Youtube video.';
        }

        $youtube = $this->getYoutubeService();

        $videoId = $file->getName();
        $listResponse = $youtube->videos->listVideos('status', ['id' => $videoId]);
        if (null === $listResponse) {
            return null;
        }
        if (0 === count($listResponse->getItems())) {
            return 'No videos found. Check out the list of available videos.';
        }

        $videoItem = $listResponse->getItems()[0];
        $status = $videoItem->getStatus();
        $status->setPrivacyStatus('public');

        $result = $youtube->videos->update('status', $videoItem);

        if (!is_string($result)) {
            $file->setActive(true);
            $file->setStatus(FileStatus::PUBLISHED);
        }

        return $result;
    }

    /**
     * @param array<FileMarker> $markers
     */
    private function createLinks(array $markers): void
    {
        foreach ($markers as $marker) {
            if (!empty($marker->getFile()->getName())) {
                $this->markersByPlace[$marker->getReport()->getMiddleGeoPlace()][] = $marker;
                $this->markersByType[self::getLinkKey($marker)][] = $marker;
            }
        }
    }

    private static function getLinkKey(FileMarker $marker): string
    {
        return match (true) {
            $marker->getCategory() === CategoryType::DANCE => CategoryType::DANCE . '-' . $marker->getAdditionalDance(),
            default => $marker->getCategoryName(),
        };
    }

    /**
     * @param array<FileMarker> $array
     * @param array<int> $exceptIds
     * @param Carbon|null $publishDate
     * @return FileMarker|null
     */
    private static function getRandomMarker(array $array, array $exceptIds, ?Carbon $publishDate): ?FileMarker
    {
        shuffle($array);

        foreach ($array as $marker) {
            if (in_array($marker->getId(), $exceptIds)) {
                continue;
            }

            $file = $marker->getFile();
            if (!$file->isYoutube()) {
                continue;
            }
            if (!$publishDate && $file->getPublishAt()) {
                continue;
            }
            if ($publishDate && $file->getPublishAt() > $publishDate) {
                continue;
            }

            return $marker;
        }

        return null;
    }

    /**
     * @param string $playlist
     * @param array<FileMarker> $markers
     * @return array
     * @throws Exception
     * @throws \Google\Exception
     */
    public function addMarkersInPlaylist(string $playlist, array $markers): array
    {
        $youtube = $this->getYoutubeService();

        $videoIds = [];
        foreach ($markers as $marker) {
            $videoId = $marker->getFile()->getName();
            if (empty($videoId)) {
                continue;
            }

            $videoIds[$marker->getId()] = $videoId;
        }

        $result = [];
        $result['amount'] = count($videoIds);
        $result['videoIds'] = $videoIds;
        $result['videos_in_playlist'] = [];

        $result['in_playlist'] = 0;
        $result['deleted_from_playlist'] = 0;
        $result['added_to_playlist'] = 0;

        $queryParams = [
            'playlistId' => $playlist,
            'maxResults' => 50,
        ];

        $amountItems = 1;
        $count = 0;
        while ($count < $amountItems) {
            try {
                $list = $youtube->playlistItems->listPlaylistItems('snippet', $queryParams);
            } catch (Exception $e) {
                $result['error'] = $e->getMessage();
                $result['error_playlist'] = $playlist;

                return $result;
            }

            foreach ($list->getItems() as $item) {
                $videoId = $item->getSnippet()->getResourceId()->getVideoId();
                ++$count;

                $result['videos_in_playlist'][] = $videoId;

                $markerId = array_search($videoId, $videoIds);
                if (false !== $markerId) {
                    ++$result['in_playlist'];
                    unset($videoIds[$markerId]);
                } else {
                    try {
                        $youtube->playlistItems->delete($item->id);
                    } catch (\Exception $e) {
                        $result['error'] = $e->getMessage();
                        $result['error_video'] = $videoId;

                        return $result;
                    }

                    ++$result['deleted_from_playlist'];
                }
            }

            $amountItems = $list->getPageInfo()->getTotalResults();
            $nextPage = $list->nextPageToken;
            $queryParams['pageToken'] = $nextPage;
        }

        foreach ($videoIds as $markerId => $videoId) {
            $resource = new YouTube\ResourceId();
            $resource->setVideoId($videoId);
            $resource->setKind('youtube#video');

            $snippet = new YouTube\PlaylistItemSnippet();
            $snippet->setPlaylistId($playlist);
            $snippet->setResourceId($resource);

            $item = new YouTube\PlaylistItem();
            $item->setSnippet($snippet);

            try {
                $youtube->playlistItems->insert('snippet', $item);
            } catch (Exception $e) {
                $result['error'] = $e->getMessage();
                $result['error_video'] = $videoId;
                $result['error_marker'] = $markerId;

                break;
            }
            ++$result['added_to_playlist'];
        }

        return $result;
    }

    public function getMarkerDescription(FileMarker $fileMarker): string
    {
        $localName = $fileMarker->getAdditionalLocalName();
        if (empty($localName)) {
            $localName = $fileMarker->getName();
        }
        $baseName = $fileMarker->getAdditionalDance();
        $danceType = $fileMarker->getAdditionalPack();
        $improvisation = $fileMarker->getAdditionalImprovisation();
        $tradition = $fileMarker->getAdditionalValue(FileMarkerAdditional::TRADITION);

        $ritual = $fileMarker->getRitual();
        $ritualText = '';
        if ($ritual) {
            $ritualPrev = $ritual->getParent();
            $ritualPrevText = $ritualPrev ? str_replace(' і паэзія', '', $ritualPrev->getName()) : '';
            $ritualText = '(' . ($ritualPrevText ? ($ritualPrevText . '; ') : '') . $ritual->getName() . ')';
        }

        if ($fileMarker->isCategoryDance() || $fileMarker->isCategoryQuadrille()) {
            if (empty($improvisation) && !in_array($baseName, ['Полька', 'Вальс', 'Абэрак', 'Сербіянка'])) {
                $improvisation = FileMarkerAdditional::IMPROVISATION_REGULATED;
            }

            $danceTypeOneWord = ' ' !== mb_substr($danceType, 1, 1) && ' ' !== mb_substr($danceType, 2, 1);

            $texts = [];
            $tradition_text = FileMarkerAdditional::getTradition($tradition);
            if (!empty($tradition_text)) {
                $texts[] = $tradition_text;
            }
            if (null === $ritual && !$fileMarker->isCategoryQuadrille()) {
                $texts[] = 'пазаабрадавы';
            }
            if ($danceTypeOneWord && FileMarkerAdditional::IMPROVISATION_VALUE === $improvisation) {
                $texts[] = FileMarkerAdditional::IMPROVISATION_VALUE;
            }
            if ('' !== $danceType && $danceTypeOneWord) {
                $texts[] = $danceType;
            }
            $texts[] = $fileMarker->isCategoryDance()
                ? mb_strtolower($fileMarker->getCategoryName())
                : mb_strtolower(CategoryType::getSingleName(CategoryType::DANCE)) .  ' тыпу кадрылі';
            if (!$danceTypeOneWord) {
                $texts[] = $danceType;
            }
            if (!empty($localName)) {
                $texts[] = TextHelper::getTextWithQuotation($localName);
            }
            if (FileMarkerAdditional::IMPROVISATION_MIKITA_CASE === $improvisation && 'Мікіта' !== $localName) {
                $texts[] = FileMarkerAdditional::IMPROVISATION_MIKITA_CASE;
            }
            if (FileMarkerAdditional::IMPROVISATION_REGULATED === $improvisation) {
                $texts[] = 'з устойлівай кампазіцыяй';
            } elseif (
                FileMarkerAdditional::IMPROVISATION_MIKITA_CASE !== $improvisation
                && FileMarkerAdditional::IMPROVISATION_VALUE !== $improvisation
                && !empty($improvisation)
            ) {
                $texts[] = $improvisation;
            }
            if (!empty($ritualText)) {
                $texts[] = $ritualText;
            }

            $text = implode(' ', $texts);

            return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
        } elseif ($fileMarker->isCategoryNotOther() && CategoryType::CHORUSES !== $fileMarker->getCategory()) {
            $texts = [];
            $tradition_text = FileMarkerAdditional::getTradition($tradition);
            if (!empty($tradition_text)) {
                $texts[] = $tradition_text;
            }
            if ('' !== $danceType) {
                $texts[] = $danceType;
            }
            if ('' !== $improvisation) {
                $texts[] = $improvisation;
            }

            $categoryName = $fileMarker->getCategoryName();
            $nameHasType =
                (!empty($localName) && !empty($categoryName) && str_contains(mb_strtolower($localName), mb_strtolower($categoryName)))
                || (CategoryType::KARAHOD === $fileMarker->getCategory() && str_contains(mb_strtolower($localName), 'танок'));
            if (!empty($categoryName) && !$nameHasType) {
                if ($fileMarker->isCategoryDanceMovements()) {
                    $texts = [
                        CategoryType::getDanceMovementName($texts),
                    ];
                } else {
                    $texts[] = empty($texts) ? $categoryName : mb_strtolower($categoryName);
                }
            }
            if (!empty($localName)) {
                $texts[] = $nameHasType ? $localName : TextHelper::getTextWithQuotation($localName);
            }
            if (!empty($ritualText)) {
                $texts[] = $ritualText;
            }

            $text = implode(' ', $texts);

            return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
        }

        return '';
    }

    /**
     * @return array<YoutubeItemDto>
     *
     * @throws Exception
     * @throws \Google\Exception
     */
    public function getAllVideosFromChannel(string $channelId): array
    {
        $youtube = $this->getYoutubeService();

        $result = [];
        $queryParams = [
            'channelId' => $channelId,
            'type' => 'video',
            'maxResults' => 50,
        ];

        $amountItems = 1;
        $count = 0;
        while ($count < $amountItems) {
            $list = $youtube->search->listSearch('id', $queryParams);

            $videoIds = [];
            foreach ($list->getItems() as $item) {
                $videoIds[] = $item->getId()->videoId;
            }
            $amountItems = $list->getPageInfo()->getTotalResults();
            $nextPage = $list->nextPageToken;

            $list = $youtube->videos->listVideos('id,snippet', ['id' => implode(',', $videoIds)]);
            foreach ($list->getItems() as $item) {
                $youtubeItem = new YoutubeItemDto($item->getId());
                $youtubeItem->title = html_entity_decode($item->getSnippet()->getTitle());
                $youtubeItem->description = $item->getSnippet()->getDescription();

                $publishedAt = $item->getSnippet()->getPublishedAt();
                $youtubeItem->publishedAt = empty($publishedAt) ? null : Carbon::parse($publishedAt);

                $result[] = $youtubeItem;
                ++$count;
            }

            $queryParams['pageToken'] = $nextPage;
        }

        return $result;
    }

    public static function getYoutubeLink(string $videoId): string
    {
        return empty($videoId) ? '' : 'https://www.youtube.com/watch?v=' . $videoId;
    }

    public static function getYoutubeCode(?string $url): ?string
    {
        if (empty($url)) {
            return null;
        }

        $parts = parse_url($url);

        if (!isset($parts['host'])) {
            return $parts['path'] ?? null;
        }

        if ('www.youtube.com' === $parts['host']) {
            parse_str($parts['query'], $params);

            return $params['v'] ?? null;
        }

        if ('youtu.be' === $parts['host']) {
            return mb_substr($parts['path'], 1);
        }

        return null;
    }

    public static function getPlaylistLink(string $playlistId): string
    {
        return 'https://www.youtube.com/playlist?list=' . $playlistId;
    }
}
