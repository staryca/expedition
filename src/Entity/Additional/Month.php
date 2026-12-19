<?php

declare(strict_types=1);

namespace App\Entity\Additional;

class Month
{
    public const int JANUARY = 1;
    public const int FEBRUARY = 2;
    public const int MARCH = 3;
    public const int APRIL = 4;
    public const int MAY = 5;
    public const int JUNE = 6;
    public const int JULY = 7;
    public const int AUGUST = 8;
    public const int SEPTEMBER = 9;
    public const int OCTOBER = 10;
    public const int NOVEMBER = 11;
    public const int DECEMBER = 12;

    private const array VARIANTS = [
        self::JANUARY => ['студзень', 'студзеня'],
        self::FEBRUARY => ['люты', 'лютага'],
        self::MARCH => ['сакавік', 'сакавіка'],
        self::APRIL => ['красавік', 'красавіка'],
        self::MAY => ['май', 'мая', 'травень', 'траўня'],
        self::JUNE => ['чэрвень', 'чэрвеня'],
        self::JULY => ['ліпень', 'ліпеня'],
        self::AUGUST => ['жнівень', 'жніўня'],
        self::SEPTEMBER => ['верасень', 'верасня'],
        self::OCTOBER => ['кастрычнік', 'кастрычніка'],
        self::NOVEMBER => ['лістапад', 'лістапада'],
        self::DECEMBER => ['снежань', 'снежня'],
    ];

    public static function getMonth(string &$text): ?int
    {
        $text = mb_strtolower($text);

        foreach (self::VARIANTS as $month => $values) {
            foreach ($values as $value) {
                if (str_starts_with($text, $value)) {
                    $text = mb_substr($text, mb_strlen($value));

                    return $month;
                }
            }
        }

        return null;
    }
}
