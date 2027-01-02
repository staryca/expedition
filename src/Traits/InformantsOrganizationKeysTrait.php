<?php

declare(strict_types=1);

namespace App\Traits;

trait InformantsOrganizationKeysTrait
{
    /** @var array<int> */
    public array $informantKeys = [];
    public ?int $organizationKey = null;

    public function getInformantKeysHash(): string
    {
        $keys = $this->informantKeys;
        sort($keys);

        return md5(implode(':', $keys));
    }
}
