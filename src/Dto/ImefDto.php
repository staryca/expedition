<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Ritual;
use Carbon\Carbon;

class ImefDto extends PlaceDto
{
    public ?Carbon $date = null;
    public string $name = '';
    public ?int $category = null;

    /** @var array<string> */
    public array $tags = [];
    public ?Ritual $ritual = null;
    /** @var array<UserDto> */
    public array $users = [];
    /** @var array<InformantDto> */
    public array $informants = [];

    // for debug
    public string $content = '';
    public string $folder = '';
}
