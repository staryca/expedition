<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\LatLonDto;
use App\Dto\MarkerFiltersDto;
use App\Entity\Additional\FileMarkerAdditional;
use App\Entity\Dance;
use App\Entity\Expedition;
use App\Entity\FileMarker;
use App\Entity\GeoPoint;
use App\Entity\Type\CategoryType;
use App\Entity\Type\FileType;
use App\Service\LocationService;
use Carbon\Carbon;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FileMarker>
 */
class FileMarkerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FileMarker::class);
    }

    public function getStatisticsByCategory(?Expedition $expedition = null): array
    {
        $qb = $this->createQueryBuilder('fm')
            ->select('COUNT(fm.id) AS cnt', 'fm.category')
            ->leftJoin('fm.reportBlock', 'rb')
            ->leftJoin('rb.report', 'r')
            ->groupBy('fm.category');

        if ($expedition) {
            $qb->andWhere('r.expedition = :expedition')
                ->setParameter('expedition', $expedition);
        }

        $records = $qb
            ->getQuery()
            ->getResult();

        $result = [];
        foreach ($records as $record) {
            $category = $record['category'];
            if (!CategoryType::isSystemType($category)) {
                $result[$category] = $record['cnt'];
            }
        }

        return $result;
    }

    public function getStatisticsByDance(?Expedition $expedition = null): array
    {
        $qb = $this->createQueryBuilder('fm')
            ->select('COUNT(fm.id) AS cnt', 'd.id')
            ->leftJoin('fm.reportBlock', 'rb')
            ->leftJoin('rb.report', 'r')
            ->leftJoin('fm.dance', 'd')
            ->groupBy('d.id')
            ->orderBy('d.name', 'ASC');

        if ($expedition) {
            $qb->andWhere('r.expedition = :expedition')
                ->setParameter('expedition', $expedition);
        }

        $records = $qb
            ->getQuery()
            ->getResult();

        $result = [];
        foreach ($records as $record) {
            $dance = $record['id'];
            if (!empty($dance)) {
                $result[$dance] = $record['cnt'];
            }
        }

        return $result;
    }

    /**
     * @param Expedition $expedition
     * @param int|null $category
     * @param Carbon|null $tillDate
     * @return array<FileMarker>
     */
    public function getMarkersByExpedition(Expedition $expedition, ?int $category = null, ?Carbon $tillDate = null): array
    {
        $qb = $this->createQueryBuilder('fm')
            ->leftJoin('fm.reportBlock', 'rb')
            ->leftJoin('fm.file', 'f')
            ->leftJoin('f.reportBlock', 'rb2')
            ->leftJoin('rb.report', 'r')
            ->leftJoin('rb2.report', 'r2')
            ->where('r.expedition = :expedition')
            ->orWhere('r2.expedition = :expedition')
            ->setParameter('expedition', $expedition);

        if ($category) {
            $qb->andWhere('fm.category = :category')
                ->setParameter('category', $category);
        }

        if ($tillDate) {
            $qb->andWhere('f.publishAt <= :tillDate')
                ->setParameter('tillDate', $tillDate);
        }

        return $qb
            ->getQuery()
            ->getResult();
    }

    public function getAllWithFullObjects(): array
    {
        return $this->createQueryBuilder('fm')
            ->addSelect('f')
            ->addSelect('rb')
            ->addSelect('rb2')
            ->addSelect('r')
            ->addSelect('r2')
            ->addSelect('gp')
            ->addSelect('gp2')
            ->leftJoin('fm.reportBlock', 'rb')
            ->leftJoin('fm.file', 'f')
            ->leftJoin('f.reportBlock', 'rb2')
            ->leftJoin('rb.report', 'r')
            ->leftJoin('rb2.report', 'r2')
            ->leftJoin('r.geoPoint', 'gp')
            ->leftJoin('r2.geoPoint', 'gp2')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param Expedition $expedition
     * @param bool|null $updated
     * @param bool $random
     * @param bool|null $published
     * @return array<FileMarker>
     */
    public function getMarkersWithFullObjects(
        Expedition $expedition,
        ?bool $updated = null,
        bool $random = false,
        ?bool $published = null,
    ): array {
        $qb = $this->createQueryBuilder('fm')
            ->addSelect('f')
            ->addSelect('rb')
            ->addSelect('rb2')
            ->addSelect('r')
            ->addSelect('r2')
            ->leftJoin('fm.reportBlock', 'rb')
            ->leftJoin('fm.file', 'f')
            ->leftJoin('f.reportBlock', 'rb2')
            ->leftJoin('rb.report', 'r')
            ->leftJoin('rb2.report', 'r2')
            ->where('r.expedition = :expedition')
            ->orWhere('r2.expedition = :expedition')
            ->setParameter('expedition', $expedition);

        if (null !== $updated) {
            $qb->andWhere('f.updated = :updated')
                ->setParameter('updated', $updated ? 'TRUE' : 'FALSE');
        }

        if (null !== $published) {
            if ($published) {
                $qb->andWhere('f.publishAt < :now')
                    ->setParameter('now', Carbon::now());
            } else {
                $qb->andWhere(
                    $qb->expr()->orX('f.publishAt > :now', 'f.publishAt IS NULL')
                );
            }
            $qb->setParameter('now', Carbon::now());
        }

        if ($random) {
            $qb->orderBy('RANDOM()');
        } else {
            $qb->orderBy('f.publishAt', 'ASC');
        }

        return $qb
            ->getQuery()
            ->getResult();
    }

    /**
     * @param Expedition $expedition
     * @return array<FileMarker>
     */
    public function getMarkersForPublish(Expedition $expedition): array
    {
        $qb = $this->createQueryBuilder('fm')
            ->leftJoin('fm.reportBlock', 'rb')
            ->leftJoin('fm.file', 'f')
            ->leftJoin('f.reportBlock', 'rb2')
            ->leftJoin('rb.report', 'r')
            ->leftJoin('rb2.report', 'r2')
            ->where('r.expedition = :expedition')
            ->orWhere('r2.expedition = :expedition')
            ->setParameter('expedition', $expedition);

        $qb->andWhere('f.active IS FALSE')
            ->andWhere('f.publishAt IS NULL');

        return $qb
            ->getQuery()
            ->getResult();
    }

    /**
     * @param GeoPoint $geoPoint
     * @return array<FileMarker>
     */
    public function getMarkersByGeoPoint(GeoPoint $geoPoint): array
    {
        return $this->createQueryBuilder('fm')
            ->leftJoin('fm.reportBlock', 'rb')
            ->leftJoin('fm.file', 'f')
            ->leftJoin('f.reportBlock', 'rb2')
            ->leftJoin('rb.report', 'r')
            ->leftJoin('rb2.report', 'r2')
            ->where('r.geoPoint = :geoPoint')
            ->orWhere('r2.geoPoint = :geoPoint')
            ->setParameter('geoPoint', $geoPoint)
            ->orderBy('fm.category', 'ASC')
            ->addOrderBy('fm.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param LatLonDto|null $dto
     * @param string|null $district
     * @param int|null $category
     * @param Dance|null $dance
     * @return array<FileMarker>
     */
    public function getMarkersInLocation(
        ?LatLonDto $dto = null,
        ?string $district = null,
        ?int $category = null,
        ?Dance $dance = null,
    ): array {
        $qb = $this->createQueryBuilder('fm');

        $qb
            ->leftJoin('fm.reportBlock', 'rb')
            ->leftJoin('fm.file', 'f')
            ->leftJoin('f.reportBlock', 'rb2')
            ->leftJoin('rb.report', 'r')
            ->leftJoin('rb2.report', 'r2')
            ->leftJoin('r.geoPoint', 'gp')
            ->leftJoin('r2.geoPoint', 'gp2')
            ->orderBy('fm.category', 'ASC')
            ->addOrderBy('fm.name', 'ASC');

        if ($dto) {
            $qb->where(
                $qb->expr()->orX(
                    $qb->expr()->andX(
                        'gp.lat between :minLat and :maxLat',
                        'gp.lon between :minLon and :maxLon',
                    ),
                    $qb->expr()->andX(
                        'gp2.lat between :minLat and :maxLat',
                        'gp2.lon between :minLon and :maxLon',
                    )
                )
            )
                ->setParameter('minLat', $dto->lat - LocationService::POINT_NEAR)
                ->setParameter('maxLat', $dto->lat + LocationService::POINT_NEAR)
                ->setParameter('minLon', $dto->lon - LocationService::POINT_NEAR * LocationService::LAT_LON_RATE)
                ->setParameter('maxLon', $dto->lon + LocationService::POINT_NEAR * LocationService::LAT_LON_RATE);
        }

        if ($district) {
            $qb->andWhere($qb->expr()->orX('gp.district = :district', 'gp2.district = :district'))
                ->setParameter('district', $district);
        }

        if ($category) {
            $qb->andWhere('fm.category = :category')
                ->setParameter('category', $category);
        }

        if ($dance) {
            $qb->andWhere('fm.dance = :dance')
                ->setParameter('dance', $dance);
        }

        return $qb
            ->getQuery()
            ->getResult();
    }

    /**
     * @param MarkerFiltersDto $markerFiltersDto
     * @return array<FileMarker>
     */
    public function getMarkersByFilters(MarkerFiltersDto $markerFiltersDto): array
    {
        $qb = $this->createQueryBuilder('fm');

        $qb
            ->leftJoin('fm.reportBlock', 'rb')
            ->leftJoin('fm.file', 'f')
            ->leftJoin('f.reportBlock', 'rb2')
            ->leftJoin('rb.report', 'r')
            ->leftJoin('rb2.report', 'r2')
            ->leftJoin('r.geoPoint', 'gp')
            ->leftJoin('r2.geoPoint', 'gp2')
            ->orderBy('fm.category', 'ASC')
            ->addOrderBy('fm.name', 'ASC');

        $categories = $markerFiltersDto->getSelectedCategories();
        if (!empty($categories)) {
            $qb->andWhere('fm.category IN (:categories)')
                ->setParameter('categories', $categories);
        }

        $dances = $markerFiltersDto->getSelectedDances();
        if (!empty($dances)) {
            $qb->andWhere('fm.dance IN (:dances)')
                ->setParameter('dances', $dances);
        }

        $rituals = $markerFiltersDto->getSelectedRituals();
        if (!empty($rituals)) {
            $qb->andWhere('fm.ritual IN (:rituals)')
                ->setParameter('rituals', $rituals);
        }

        $regions = $markerFiltersDto->getSelectedRegions();
        if (!empty($regions)) {
            $qb->andWhere($qb->expr()->orX('gp.region IN (:regions)', 'gp2.region IN (:regions)'))
                ->setParameter('regions', $regions);
        }

        $districts = $markerFiltersDto->getSelectedDistricts();
        if (!empty($districts)) {
            $qb->andWhere($qb->expr()->orX('gp.district IN (:districts)', 'gp2.district IN (:districts)'))
                ->setParameter('districts', $districts);
        }

        $places = $markerFiltersDto->getSelectedPlaces();
        if (!empty($places)) {
            $qb->andWhere($qb->expr()->orX('gp.id IN (:places)', 'gp2.id IN (:places)'))
                ->setParameter('places', $places);
        }

        $packs = $markerFiltersDto->getSelectedPackNames();
        if (!empty($packs)) {
            $qb->andWhere("JSON_GET_FIELD_AS_TEXT(fm.additional, '" . FileMarkerAdditional::DANCE_TYPE . "') IN (:packs)")
                ->setParameter('packs', $packs);
        }

        return $qb
            ->getQuery()
            ->getResult();
    }

    /**
     * @param FileMarker $fileMarker
     * @return array<string>
     */
    public function getTagNamesByMarker(FileMarker $fileMarker): array
    {
        $records = $this->createQueryBuilder('fm')
            ->select('t.name')
            ->leftJoin('fm.tags', 't')
            ->where('fm.id = :markerId')
            ->setParameter('markerId', $fileMarker->getId())
            ->getQuery()
            ->getResult();

        $result = [];
        foreach ($records as $record) {
            $result[] = $record['name'];
        }

        return $result;
    }

    /**
     * @param bool $isFuture
     * @param int|null $amount
     * @return array<FileMarker>
     */
    public function getMarkersByPublish(bool $isFuture = true, ?int $amount = null): array
    {
        $qb = $this->createQueryBuilder('fm');

        $qb
            ->leftJoin('fm.reportBlock', 'rb')
            ->leftJoin('fm.file', 'f')
            ->leftJoin('f.reportBlock', 'rb2')
            ->leftJoin('rb.report', 'r')
            ->leftJoin('rb2.report', 'r2')
            ->leftJoin('r.geoPoint', 'gp')
            ->leftJoin('r2.geoPoint', 'gp2')
            ->where('f.publishAt = :isFuture')
            ->orderBy('f.publishAt', $isFuture ? 'ASC' : 'DESC')
            ->addOrderBy('RANDOM()');

        $sign = $isFuture ? '>' : '<';
        $qb->where('f.publishAt ' . $sign . ' :isFuture')
            ->setParameter('isFuture', Carbon::now());

        if ($amount) {
            $qb->setMaxResults($amount);
        }

        return $qb
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<FileMarker>
     */
    public function getAllPublishedVideos(): array
    {
        return $this->createQueryBuilder('fm')
            ->addSelect('f')
            ->addSelect('rb')
            ->addSelect('rb2')
            ->addSelect('r')
            ->addSelect('r2')
            ->addSelect('gp')
            ->addSelect('gp2')
            ->leftJoin('fm.reportBlock', 'rb')
            ->leftJoin('fm.file', 'f')
            ->leftJoin('f.reportBlock', 'rb2')
            ->leftJoin('rb.report', 'r')
            ->leftJoin('rb2.report', 'r2')
            ->leftJoin('r.geoPoint', 'gp')
            ->leftJoin('r2.geoPoint', 'gp2')
            ->where("f.type = :fileType")
            ->andWhere('f.publishAt <= :now')
            ->setParameter('fileType', FileType::TYPE_YOUTUBE)
            ->setParameter('now', Carbon::now())
            ->getQuery()
            ->getResult();
    }
}
