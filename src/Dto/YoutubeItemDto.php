<?php

declare(strict_types=1);

namespace App\Dto;

use Carbon\Carbon;

class YoutubeItemDto
{
    public string $id;
    public ?Carbon $publishedAt = null;
    public string $title = '';
    public ?string $description = null;

    public function __construct(string $id)
    {
        $this->id = $id;
    }
}
