<?php

declare(strict_types=1);

namespace App\Parser;

use League\Csv\Exception;
use League\Csv\InvalidArgument;
use League\Csv\Reader;

class BaseParser
{
    /**
     * @throws Exception
     * @throws InvalidArgument
     */
    protected function getCsvReader(string $content, bool $withColumnNames = true): Reader
    {
        $csv = Reader::fromString($content);
        $csv->setDelimiter(';');
        $csv->setEnclosure('"');
        if ($withColumnNames) {
            $csv->setHeaderOffset(0);
        }

        return $csv;
    }
}
