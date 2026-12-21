<?php

declare(strict_types=1);

namespace App\Dto;

class FileDto extends FilePathDto
{
    public const string NOTES_PART = 'бок ';

    public ?int $type = null;

    public ?string $notes = null;

    /** @var array<FileMarkerDto> */
    public array $markers = [];

    /** @var array<VideoItemDto> */
    public array $videoItems = [];
}
