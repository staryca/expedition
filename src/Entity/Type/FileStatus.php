<?php

declare(strict_types=1);

namespace App\Entity\Type;

class FileStatus
{
    public const int NEED_CHECK = 0;
    public const int HIDDEN = 1;
    public const int NEED_PROCESS = 2;
    public const int PROCESSING = 3;
    public const int PROCESSED = 4;
    public const int PUBLISHED = 5;
}
