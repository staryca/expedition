<?php

declare(strict_types=1);

namespace App\Entity\Additional;

class FileMarkerAdditional
{
    // Columns
    public const string LOCAL_NAME = 'localName';
    public const string BASE_NAME = 'baseName';
    public const string YOUTUBE = 'youtube';
    public const string DANCE_TYPE = 'danceType';
    public const string IMPROVISATION = 'improvisation';
    public const string RITUAL = 'ritual';
    public const string TRADITION = 'tradition';
    public const string SOURCE = 'source';
    public const string DATE_ACTION_NOTES = 'dateActionNotes';
    public const string TMKB = 'tmkb';
    public const string NUMBER = 'number';
    public const string AND_OTHERS = 'andOthers';

    // For debug and andOther
    public const string INFORMANTS_TEXT = 'informantsText';

    // Values
    public const string TRADITION_LATE = 'познетрадыцыйны';
    public const string TRADITION_ARCHAIC = 'архаіка';
    public const string TRADITION_EARLY = 'раннетрадыцыйны';

    public const string IMPROVISATION_REGULATED = 'рэгламентаваны';
    public const string IMPROVISATION_VALUE = 'імправізацыйны';
    public const string IMPROVISATION_COMMANDS = 'з камандамі';
    public const string IMPROVISATION_MIKITA_CASE = 'тыпу Мікіта';
    public const string IMPROVISATION_QUADRILLE = 'кадрыльнага тыпу';

    // status fields
    public const string STATUS_UPDATED = 'statusUpdated';
    public const string STATUS_ACTIVE = 'statusActive';
    public const string STATUS_SCHEDULED = 'statusScheduled';

    public static function getTradition(string $value): string
    {
        $value = mb_strtolower($value);

        if (self::TRADITION_LATE === $value) {
            return self::TRADITION_LATE;
        }

        if (self::TRADITION_ARCHAIC === $value || self::TRADITION_EARLY === $value) {
            return self::TRADITION_EARLY;
        }

        return '';
    }

    public static function getImprovisation(string $value): string
    {
        $value = mb_strtolower(mb_substr($value, 0, 1)) . mb_substr($value, 1);
        $value = str_replace(
            ['тып ', 'рэгламентаваныя рухі'],
            ['тыпу ', self::IMPROVISATION_REGULATED],
            $value
        );

        return $value;
    }

    public static function getAllImprovisations(): array
    {
        return [
            1 => self::IMPROVISATION_VALUE,
            2 => self::IMPROVISATION_COMMANDS,
            3 => self::IMPROVISATION_MIKITA_CASE,
            4 => self::IMPROVISATION_QUADRILLE,
        ];
    }
}
