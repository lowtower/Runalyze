<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryGroup;

use App\Entity\EquipmentType as EquipmentTypeEntity;
use Runalyze\Common\Enum\AbstractEnum;

final class QueryGroups extends AbstractEnum
{
    public const string MONTH = 'month';

    public const string YEAR = 'year';

    public const string SPORT = 'sport';

    public const string TYPE = 'type';

    public const string EQUIPMENT_TYPE = 'equipment';

    public static function getEnumForEquipmentType(EquipmentTypeEntity $equipmentType): string
    {
        return self::EQUIPMENT_TYPE . '_' . $equipmentType->getId();
    }
}
