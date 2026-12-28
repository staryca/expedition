<?php

declare(strict_types=1);

namespace App\Tests\Service\YoutubeService;

use App\Entity\Additional\FileMarkerAdditional;
use App\Entity\File;
use App\Entity\FileMarker;
use App\Entity\Type\CategoryType;
use App\Entity\Type\FileType;
use App\Helper\TextHelper;
use App\Repository\FileMarkerRepository;
use App\Service\YoutubeService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class MarkerDescriptionTest extends TestCase
{
    private YoutubeService $service;

    public function setUp(): void
    {
        $this->service = new YoutubeService(
            '',
            new TextHelper(),
            $this->createMock(UrlGeneratorInterface::class),
            $this->createMock(RequestStack::class),
            $this->createMock(FileMarkerRepository::class)
        );
    }

    #[DataProvider('dataMarkers')]
    public function testMarkerDescription(string $exceptedDescription, int $category, array $additional): void
    {
        $marker = new FileMarker(new File(FileType::TYPE_OTHER));
        $marker->setCategory($category);
        $marker->setAdditional($additional);

        $description = $this->service->getMarkerDescription($marker);
        self::assertEquals($exceptedDescription, $description);
    }

    public static function dataMarkers(): array
    {
        return [
            ['Пазаабрадавы танец "Карапет" з устойлівай кампазіцыяй', CategoryType::DANCE, [
                FileMarkerAdditional::LOCAL_NAME => 'Карапет',
            ]],
            ['Песня "Гоп, мае чаравічкі"', CategoryType::SONGS, [
                FileMarkerAdditional::LOCAL_NAME => 'Гоп, мае чаравічкі',
            ]],
            ['Танец-гульня "Танец з хустачкай"', CategoryType::DANCE_GAME, [
                FileMarkerAdditional::LOCAL_NAME => 'Танец з хустачкай',
            ]],
            ['Рухі танца "Ойра"', CategoryType::DANCE_MOVEMENTS, [
                FileMarkerAdditional::LOCAL_NAME => 'Ойра',
            ]],
            ['Абрад "Вынас каравая"', CategoryType::CEREMONY, [
                FileMarkerAdditional::LOCAL_NAME => 'Вынас каравая',
            ]],
            ['Найгрыш "Полька"', CategoryType::MELODY, [
                FileMarkerAdditional::LOCAL_NAME => 'Полька',
            ]],

            ['Пазаабрадавы імправізацыйны сольны танец', CategoryType::DANCE, [
                FileMarkerAdditional::IMPROVISATION => 'імправізацыйны',
                FileMarkerAdditional::DANCE_TYPE => 'сольны',
            ]],
            ['Рухі сольнага мужчынскага імправізацыйнага танца', CategoryType::DANCE_MOVEMENTS, [
                FileMarkerAdditional::IMPROVISATION => 'імправізацыйны',
                FileMarkerAdditional::DANCE_TYPE => 'сольны мужчынскі',
            ]],
        ];
    }
}
