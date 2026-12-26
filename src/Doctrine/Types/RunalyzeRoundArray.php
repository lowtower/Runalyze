<?php

declare(strict_types=1);

namespace App\Doctrine\Types;

use App\Component\Activity\Round\RoundCollection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

class RunalyzeRoundArray extends Type
{
    public const string RUNALYZE_ROUND_ARRAY = 'runalyze_round_array';

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getClobTypeDeclarationSQL($column);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (! ($value instanceof RoundCollection) || $value->isEmpty()) {
            return null;
        }

        return $value->toString();
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): RoundCollection
    {
        return RoundCollection::fromString((string) $value);
    }
}
