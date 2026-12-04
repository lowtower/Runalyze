<?php

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryGroup;

use Runalyze\Bundle\CoreBundle\Entity\EquipmentType as EquipmentTypeEntity;
use Runalyze\Common\Enum\AbstractEnum;
use Runalyze\Common\Enum\AbstractEnumFactoryTrait;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

final class QueryGroups extends AbstractEnum
{
    use AbstractEnumFactoryTrait;

    public static function get(int|string $enum, TranslatorInterface $translator): object
    {
        if (self::$ClassNames === null) {
            self::generateNamespace();
            self::generateClassNamesArray();
        }

        if (! isset(self::$ClassNames[$enum])) {
            throw new \InvalidArgumentException('Invalid enum "' . $enum . '".');
        }

        $className = self::$Namespace . '\\' . self::$ClassNames[$enum];

        return new $className($translator);
    }

    public const string MONTH = 'month';

    public const string YEAR = 'year';

    public const string SPORT = 'sport';

    public const string TYPE = 'type';

    public const string EQUIPMENT_TYPE = 'equipment';

    public static function getEnumForEquipmentType(EquipmentTypeEntity $equipmentType): string
    {
        return self::EQUIPMENT_TYPE . '_' . $equipmentType->getId();
    }

    /**
     * @throws \ArgumentCountError when the bare equipment enum is used without an equipment type id
     * @throws \InvalidArgumentException when the enum is unknown
     */
    public static function getGroup(string $enum, ?TranslatorInterface $translator = null): QueryGroupInterface
    {
        $translator ??= TranslatorRegistry::translator();

        if ($enum === self::EQUIPMENT_TYPE) {
            throw new \ArgumentCountError('Query group "' . self::EQUIPMENT_TYPE . '" requires an equipment type id suffix, e.g. "' . self::EQUIPMENT_TYPE . '_1".');
        }

        if (substr($enum, 0, strlen(self::EQUIPMENT_TYPE) + 1) === self::EQUIPMENT_TYPE . '_') {
            return new EquipmentType((int) substr($enum, strlen(self::EQUIPMENT_TYPE) + 1));
        }

        return self::get($enum, $translator);
    }
}
