<?php

declare(strict_types=1);

namespace App\Helper;

use Carbon\Carbon;

class DateHelper
{
    public static function getDate(string $date): ?Carbon
    {
        if (4 === strlen($date)) {
            $year = (int) $date;
            if ($year < 1900 || $year > 2020) {
                return null;
            }
            $result = Carbon::createFromDate($year, 1, 1); // 01/01 as unknown
        } else {
            try {
                $result = Carbon::createFromFormat('d.m.Y', $date);
                if ($result->year < 20) {
                    $result->year += 2000;
                }
                if ($result->year < 100) {
                    $result->year += 1900;
                }
            } catch (\Exception $e) {
                return null;
            }
        }

        return $result;
    }

    public static function getYear(string $text): ?Carbon
    {
        $year = null;

        $pos = mb_strpos($text, '19');
        if (false !== $pos) {
            $year = (int) mb_substr($text, $pos);
        } else {
            $pos = mb_strpos($text, '20');
            if (false !== $pos) {
                $year = (int) mb_substr($text, $pos);
            }
        }

        return $year > 0 ? self::getDate((string) $year) : null;
    }
}
