<?php

declare(strict_types=1);

namespace App\Entity\Type;

class TaskStatus
{
    public const int NEW = 0;
    public const int TIP = 1;
    public const int QUESTION = 2;

    public const int DONE = 8;
    public const int CANCELLED = 9;

    public const array STATUSES = [
        self::NEW => 'Планы/дзеяньне',
        self::TIP => 'Наводка',
        self::QUESTION => 'Пытаньне',
    ];

    private const array ICONS = [
        self::NEW => 'bi-envelope-open-heart',
        self::TIP => 'bi-truck',
        self::QUESTION => 'bi-question-square',
        self::DONE => 'bi-check',
        self::CANCELLED => 'bi-close',
    ];

    public static function getIcon(int $status): ?string
    {
        return self::ICONS[$status] ?? null;
    }
}
