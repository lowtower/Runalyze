<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Doctrine\Types;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonType;

/**
 * JSON column for arrays. Any other stored value, e.g. a number, is read as null.
 */
class JsonArrayType extends JsonType
{
    public const string JSON_ARRAY = 'json_array';

    /**
     * @return array<array-key, mixed>|null
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?array
    {
        $array = parent::convertToPHPValue($value, $platform);

        return is_array($array) ? $array : null;
    }
}
