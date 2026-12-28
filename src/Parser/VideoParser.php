<?php

declare(strict_types=1);

namespace App\Parser;

use App\Dto\FileDto;
use App\Dto\VideoItemDto;
use App\Entity\Additional\FileMarkerAdditional;
use App\Entity\Type\CategoryType;
use App\Entity\Type\FileType;
use App\Helper\TextHelper;
use App\Parser\Columns\VideoKozColumns;
use App\Repository\PackRepository;
use App\Service\LocationService;
use App\Service\PersonService;
use App\Service\YoutubeService;
use Carbon\Carbon;
use League\Csv\Exception;
use League\Csv\InvalidArgument;

class VideoParser extends BaseParser
{
    public function __construct(
        private readonly LocationService $locationService,
        private readonly PersonService $personService,
        private readonly PackRepository $packRepository,
    ) {
    }

    private static function getValue(array $array, string $key): ?string
    {
        if (array_key_exists($key, $array)) {
            return trim($array[$key]);
        }

        return null;
    }

    /**
     * @param string $content
     * @return FileDto[]
     * @throws Exception
     * @throws InvalidArgument
     */
    public function parseFilesFromTable(string $content): array
    {
        /** @var array<FileDto> $files */
        $files = [];

        $csv = $this->getCsvReader($content);
        $header = $csv->getHeader();
        foreach ($csv->getRecords($header) as $record) {
            $filename = $record[VideoKozColumns::FILENAME];
            [$filename] = TextHelper::getNotes($filename);

            if ('0' === $record[VideoKozColumns::VISIBLE]) {
                continue;
            }

            $file = new FileDto('');
            $file->path = $filename;
            $file->name = (string)YoutubeService::getYoutubeCode(self::getValue($record, VideoKozColumns::YOUTUBE));
            $file->type = FileType::TYPE_YOUTUBE;

            $videoDto = new VideoItemDto();
            $number = self::getValue($record, VideoKozColumns::NUMBER);
            $videoDto->number = empty($number) ? null : (int) $number;

            $videoDto->category = CategoryType::findId($record[VideoKozColumns::TYPE_RECORD], '');
            $videoDto->baseName = self::getValue($record, VideoKozColumns::BASE_NAME);
            $videoDto->localName = $record[VideoKozColumns::LOCAL_NAME] ?? null;
            $videoDto->pack = $this->packRepository->getPackByName(
                self::getValue($record, VideoKozColumns::TYPE_DANCE)
            );
            $videoDto->improvisation = FileMarkerAdditional::getImprovisation(
                self::getValue($record, VideoKozColumns::IMPROVISATION)
            );
            $videoDto->ritual = self::getValue($record, VideoKozColumns::RITUAL);
            $videoDto->tradition = self::getValue($record, VideoKozColumns::TRADITION);
            $videoDto->notes = self::getValue($record, VideoKozColumns::DESCRIPTION);
            $videoDto->source = self::getValue($record, VideoKozColumns::SOURCE);
            $videoDto->texts = self::getValue($record, VideoKozColumns::TEXTS);
            $videoDto->tmkb = self::getValue($record, VideoKozColumns::TMKB);

            $subDistrict = self::getValue($record, VideoKozColumns::SOVIET);
            $village = self::getValue($record, VideoKozColumns::VILLAGE);
            if (str_contains($village, '?')) {
                $village = '';
            }

            $locationText = '';
            $location = $this->locationService->parsePlace(
                $village,
                self::getValue($record, VideoKozColumns::DISTINCT),
                empty($subDistrict) ? null : $subDistrict . ' ' . LocationService::SUBDISTRICT,
                $locationText
            );
            $geoPointId = self::getValue($record, VideoKozColumns::MAP_INDEX);
            if ($location && !empty($geoPointId) && $location->getId() !== $geoPointId) {
                throw new \Exception(sprintf(
                    'Bad location "%s" and Map index "%s", row #%d: %s',
                    $location->getFullBeName(),
                    $geoPointId,
                    count($files) + 1,
                    implode(';', $record)
                ));
            }
            if ($location) {
                $videoDto->geoPoint = $location;
            } else {
                $videoDto->place = $locationText;
            }

            $organizationName = self::getValue($record, VideoKozColumns::ORGANIZATION);
            $videoDto->organizationName = empty($organizationName) ? null : $organizationName;

            $videoDto->informantsText = self::getValue($record, VideoKozColumns::INFORMANTS); // need for 'і іншыя'
            if (!empty($videoDto->informantsText)) {
                $videoDto->informants = $this->personService->getInformants($videoDto->informantsText, '');
            }
            if (isset($record[VideoKozColumns::MUSICIANS])) {
                $videoDto->informants =
                    [
                        ...$videoDto->informants,
                        ...$this->personService->getInformants($record[VideoKozColumns::MUSICIANS], '', true),
                    ];
            }

            $dateAction = self::getValue($record, VideoKozColumns::DATE_RECORD);
            if (!empty($dateAction)) {
                if ('(' === $dateAction[0]) {
                    $dateActionNotes = trim(str_replace(['(', ')'], '', $dateAction));
                    $videoDto->dateActionNotes = $dateActionNotes;
                } elseif (strlen($dateAction) < 5) {
                    $videoDto->dateAction = Carbon::createFromDate((int) $dateAction, 1, 1);
                } else {
                    try {
                        $videoDto->dateAction = Carbon::createFromFormat('d.m.Y', $dateAction);
                    } catch (\Exception $e) {
                        throw new \Exception(sprintf(
                            'Bad date "%s", row #%d: %s',
                            $dateAction,
                            count($files) + 1,
                            implode(';', $record)
                        ));
                    }
                }
            }

            $file->video = $videoDto;
            $files[] = $file;
        }

        return $files;
    }

    public function parseFromYoutube(string $videoId, string $title, string $description): VideoItemDto
    {
        $videoDto = new VideoItemDto();
        $videoDto->number = null;

        $locationText = '';
        $location = $this->locationService->parsePlace($title, null, null, $locationText);
        if ($location) {
            $videoDto->geoPoint = $location;
        } else {
            $videoDto->place = $locationText;
        }

        $videoDto->category = CategoryType::findId($title, '');
        $videoDto->baseName = null;
        $videoDto->localName = $title;
        $videoDto->pack = null;
        $videoDto->improvisation = null;
        $videoDto->ritual = null;
        $videoDto->tradition = null;
        $videoDto->notes = $description;
        $videoDto->source = null;
        $videoDto->texts = null;

        return $videoDto;
    }
}
