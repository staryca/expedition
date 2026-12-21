<?php

declare(strict_types=1);

namespace App\Tests\Entity\Musician;

use App\Entity\Additional\Musician;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IsMusicianTest extends TestCase
{
    #[DataProvider('dataProviderIsMusician')]
    public function testIsMusician(string $text, bool $isMusician): void
    {
        self::assertEquals($isMusician, Musician::isMusician($text));
    }

    public static function dataProviderIsMusician(): array
    {
        return [
            [' ', false],
            ['Свадзебны марш', false],
            ['скрыпка', true],
        ];
    }
}
