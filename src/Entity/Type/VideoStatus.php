<?php

declare(strict_types=1);

namespace App\Entity\Type;

class VideoStatus
{
    public const int NEED_CHECK = 0;
    public const int HIDDEN = 1;
    public const int PUBLISHED = 2;
}
