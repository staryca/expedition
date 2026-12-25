<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\MarkerFiltersDto;
use App\Entity\Expedition;
use App\Entity\FileMarker;
use App\Entity\GeoPoint;
use App\Entity\Type\CategoryType;
use App\Helper\TextHelper;
use App\Repository\DistrictRepository;
use App\Repository\FileMarkerRepository;
use App\Repository\PackRepository;
use App\Repository\RegionRepository;
use League\Csv\CannotInsertRecord;
use League\Csv\Exception;
use League\Csv\Writer;

readonly class MarkerService
{
    public function __construct(
        private FileMarkerRepository $fileMarkerRepository,
        private RegionRepository $regionRepository,
        private DistrictRepository $districtRepository,
        private PackRepository $packRepository,
    ) {
    }

    public function getGroupedMarkersByExpedition(Expedition $expedition): array
    {
        $markers = $this->fileMarkerRepository->getMarkersWithFullObjects($expedition);

        return self::groupMarkersByCategory($markers);
    }

    public function getGroupedMarkersByGeoPoint(GeoPoint $geoPoint): array
    {
        $markers = $this->fileMarkerRepository->getMarkersByGeoPoint($geoPoint);

        return self::groupMarkersByCategory($markers);
    }

    public function getGroupedMarkersInLocation(?GeoPoint $geoPoint = null, ?string $district = null): array
    {
        $markers = $this->fileMarkerRepository->getMarkersInLocation($geoPoint?->getLatLonDto(), $district);

        return self::groupMarkersByCategory($markers);
    }

    /**
     * @param array<FileMarker> $markers
     * @return array<int, array<FileMarker>>
     */
    private static function groupMarkersByCategory(array $markers): array
    {
        $result = [];
        foreach ($markers as $marker) {
            $category = $marker->getCategory();
            $result[$category][] = $marker;
        }

        return $result;
    }

    /**
     * @param array<FileMarker> $markers
     * @return array<string, array<FileMarker>>
     */
    private static function groupMarkersByNotes(array $markers, ?int $category = null): array
    {
        $result = [];
        foreach ($markers as $marker) {
            $notes = $marker->getNotes();
            $notes = mb_strtolower((string) $notes);
            $notes = str_replace(['інф.:', '?', 'няпоўная'], '', $notes);
            [$notes] = TextHelper::getNotes($notes);

            $parts = TextHelper::explodeWithBrackets(['"', '“', '.', ','], $notes);
            $notes = ('' === trim($parts[0]) && isset($parts[1])) ? $parts[1] : $parts[0];

            if (null !== $category) {
                $notes = str_replace(
                    [mb_strtolower(CategoryType::getSingleName($category)), mb_strtolower(CategoryType::getManyOrSingleName($category))],
                    '',
                    $notes
                );
            }
            $notes = mb_ucfirst(trim($notes));
            if ('' === $notes) {
                $notes = '(нявызначаныя)';
            }
            $result[$notes][] = $marker;
        }

        ksort($result);

        return $result;
    }

    public function getSongsInLocation(?GeoPoint $geoPoint = null, ?string $district = null): array
    {
        $category = CategoryType::SONGS;
        $markers = $this->fileMarkerRepository->getMarkersInLocation($geoPoint?->getLatLonDto(), $district, $category);

        return self::groupMarkersByNotes($markers, $category);
    }

    /**
     * @param array<string, array<FileMarker>> $markerGroups
     * @return Writer
     * @throws CannotInsertRecord
     * @throws Exception|\Throwable
     */
    public function generateCsvFromMarkers(array $markerGroups): Writer
    {
        $csv = Writer::fromString();
        $csv->setDelimiter(';');

        $csv->insertOne(['Назва', 'Месца', 'Дадаткова', 'Крыніца']);

        foreach ($markerGroups as $groupName => $markers) {
            $csv->insertOne([$groupName, '', '', '']);

            foreach ($markers as $marker) {
                $year = $marker->getReport()?->getDateActionYear();
                $place = $marker->getReport()?->getGeoPoint()?->getName();

                $csv->insertOne([
                    empty($marker->getName()) ? ' ' : $marker->getName(),
                    empty($place) ? ' ' : $place,
                    empty($marker->getNotes()) ? ' ' : $marker->getNotes(),
                    ($year ? $year . ', ' : '') . $marker->getReport()?->getExpedition()->getShortName()
                ]);
            }
        }

        return $csv;
    }

    public function detectCategoriesByTags(FileMarker $marker): array
    {
        $categories = [];

        foreach ($marker->getTags() as $tag) {
            $category = CategoryType::getCategoryByTags($tag->getName());
            if (null !== $category) {
                $categories[$category] = 1;
            }
            $category = CategoryType::detectCategory($tag->getName());
            if (null !== $category) {
                $categories[$category] = 1;
            }
            $category = CategoryType::detectCategoryByName($tag->getName());
            if (null !== $category) {
                $categories[$category] = 1;
            }
        }

        return array_keys($categories);
    }

    /**
     * @param array<FileMarker> $markers
     * @param array $selected
     * @return MarkerFiltersDto
     */
    public function getFilters(array $markers, array $selected = []): MarkerFiltersDto
    {
        $markerFilters = new MarkerFiltersDto(count($markers));

        foreach ($markers as $marker) {
            $category = $marker->getCategory();
            $markerFilters->incCategory($category);

            $ritual = $marker->getRitual();
            if (null !== $ritual) {
                $markerFilters->incRitual($ritual);
            }

            $dance = $marker->getDance();
            if (null !== $dance) {
                $markerFilters->incDance($dance);
            }

            $geoPoint = $marker->getReport()?->getGeoPoint();
            if (null !== $geoPoint) {
                $markerFilters->incGeoPoint($geoPoint);
            }

            $pack = $marker->getAdditionalPack();
            if (!empty($pack)) {
                $markerFilters->incPack($pack);
            }

            $improvisation = $marker->getAdditionalImprovisation();
            if (!empty($improvisation)) {
                $markerFilters->incImprovisation($improvisation);
            }

            foreach ($marker->getTags() as $tag) {
                $markerFilters->incTag($tag);
            }
        }

        if (!empty($selected)) {
            $markerFilters->setSelected($selected);
        }

        $regions = $this->regionRepository->getAllRegions();
        $markerFilters->setRegionKeys($regions);

        $districts = $this->districtRepository->getAllDistricts();
        $markerFilters->setDistrictKeys($districts);

        $packs = $this->packRepository->getAllPacks();
        $markerFilters->setPackKeys($packs);

        return $markerFilters;
    }
}
