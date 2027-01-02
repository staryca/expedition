<?php

declare(strict_types=1);

namespace App\Tests\Handler\VopisDetailedHandler\WithoutTimeTest;

use App\Dto\InformantDto;
use App\Dto\OrganizationDto;
use App\Handler\VopisDetailedHandler;
use App\Manager\ReportManager;
use App\Parser\VopisDetailedParser;
use App\Repository\DanceRepository;
use App\Repository\ExpeditionRepository;
use App\Repository\GeoPointRepository;
use App\Repository\UserRepository;
use App\Service\CategoryService;
use App\Service\DanceService;
use App\Service\LocationService;
use App\Service\PersonService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class VopisDetailedHandlerTest extends TestCase
{
    private VopisDetailedHandler $handler;

    public function setUp(): void
    {
        parent::setUp();

        $geoPointRepository = $this->createMock(GeoPointRepository::class);

        $locationService = new LocationService($geoPointRepository);
        $expeditionRepository = $this->createMock(ExpeditionRepository::class);
        $personService = new PersonService();
        $userRepository = $this->createMock(UserRepository::class);
        $reportManager = $this->createMock(ReportManager::class);

        $danceRepository = $this->createMock(DanceRepository::class);
        $danceService = new DanceService($danceRepository);
        $categoryService = new CategoryService($danceService);
        $parser = new VopisDetailedParser($locationService, $categoryService, $danceService);

        $this->handler = new VopisDetailedHandler(
            $parser,
            $expeditionRepository,
            $personService,
            $userRepository,
            $reportManager
        );
    }

    public function testBase(): void
    {
        $filename = __DIR__ . '/vopis.csv';
        $subjects = $this->handler->checkFile($filename);

        $this->assertCount(2, $subjects);
        $subject = $subjects[0];
        $this->assertEquals('Стужка 1971-01', $subject->name);
        $this->assertCount(1, $subject->files);
        $this->assertEquals('Бок ІІ', $subject->files[0]->name);
        $this->assertCount(8, $subject->files[0]->markers);
        $this->assertEquals('Хрэсьбінная', $subject->files[0]->markers[6]->name);
        $this->assertEquals('хрэсьбінная песня', $subject->files[0]->markers[6]->notes);

        $subject = $subjects[1];
        $this->assertEquals('Стужка 1971-02', $subject->name);
        $this->assertCount(1, $subject->files);
        $this->assertEquals('Бок І', $subject->files[0]->name);
        $this->assertCount(5, $subject->files[0]->markers);

        /* Detect organizations and informants */
        /** @var array<OrganizationDto> $organizations */
        $organizations = [];
        /** @var array<InformantDto> $informants */
        $informants = [];
        $this->handler->detectOrganizationsAndInformants($subjects, $organizations, $informants);

        $this->assertCount(1, $organizations);
        $organization = $organizations[1];
        $this->assertEquals('сямейнае трыё цымбалістаў', $organization->name);
        $this->assertEquals('в. Пожарцы, Пастаўскі раён', $organization->place);
        $this->assertCount(3, $organization->informants);
        $this->assertCount(3, $organization->informantKeys);

        $this->assertCount(8, $informants);
        $informant = $informants[0];
        $this->assertEquals('Мацкевіч Вольга Ўладзіміраўна', $informant->name);
        $this->assertEquals(1902, $informant->birth);
        $this->assertEquals('в. Празарокі, Глыбоцкі раён', $informant->place);
        $this->assertNull($informant->birthPlace);
        $informant = $informants[1];
        $this->assertEquals('Мацкевіч Іван Іосіфавіч', $informant->name);
        $this->assertEquals(1922, $informant->birth);
        $this->assertEquals('в. Пожарцы, Пастаўскі раён', $informant->place);
        $informant = $informants[2];
        $this->assertEquals('Марыя Ігнацьеўна', $informant->name);
        $this->assertEquals(1922, $informant->birth);
        $this->assertEquals('в. Пожарцы, Пастаўскі раён', $informant->place);
        // ... (only 3 from 7)

        /* Create reports */
        $reportsData = $this->handler->createReportsData($subjects);

        $this->assertCount(3, $reportsData);

        $report = $reportsData[0];
        $this->assertEquals('в. Празарокі, Глыбоцкі раён', $report->place);
        $this->assertEquals('01/01/1971', $report->dateAction->format('d/m/Y'));
        $this->assertCount(2, $report->blocks);

        $report = $reportsData[1];
        $this->assertEquals('в. Пожарцы, Пастаўскі раён', $report->place);
        $this->assertEquals('01/01/1971', $report->dateAction->format('d/m/Y'));
        $this->assertCount(2, $report->blocks);

        $report = $reportsData[2];
        $this->assertEquals('в. Руднікі`, Глыбоцкі раён', $report->place);
        $this->assertEquals('01/01/1971', $report->dateAction->format('d/m/Y'));
        $this->assertCount(5, $report->blocks);
        $this->assertCount(0, $report->blocks[0]->informantKeys);
        $this->assertCount(1, $report->blocks[1]->informantKeys);
        $this->assertContains(4, $report->blocks[1]->informantKeys);
        $this->assertCount(1, $report->blocks[2]->informantKeys);
        $this->assertContains(5, $report->blocks[2]->informantKeys);
        $this->assertCount(0, $report->blocks[3]->informantKeys);
        $this->assertCount(2, $report->blocks[4]->informantKeys);
        $this->assertContains(6, $report->blocks[4]->informantKeys);
        $this->assertContains(7, $report->blocks[4]->informantKeys);
    }
}
