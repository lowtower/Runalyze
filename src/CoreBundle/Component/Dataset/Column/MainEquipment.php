<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchLink;

final class MainEquipment extends AbstractEquipment
{
    public function label(): string
    {
        return $this->translator->trans('Main Equipment');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Equipment');
    }

    public function description(): string
    {
        return $this->translator->trans('You can choose a main equipment type for each sport in your sport configuration. '
                . 'Equipment objects of this type will be shown with their names.');
    }

    public function stringFor(DatasetContext $context): string
    {
        if ($context->hasData(self::CONCAT_EQUIPMENT_KEY) && $context->data(self::CONCAT_EQUIPMENT_KEY) != '') {
            $ids = explode(',', $context->data(self::CONCAT_EQUIPMENT_KEY));
            $metadata = $context->metadata();
            $mainTypeID = $context->sport()
                ->mainEquipmentTypeID();
            $names = [];

            foreach (array_unique($ids) as $id) {
                $Equipment = $metadata->equipment((int) $id);

                if ($Equipment->typeid() === $mainTypeID) {
                    $name = htmlspecialchars($Equipment->name());
                    $names[] = $context->isShared() ? $name : SearchLink::to('equipmentid', (int) $id, $name);
                }
            }

            return implode(', ', $names);
        }

        return '';
    }

    public function cssClass(): string
    {
        return 'small nowrap';
    }
}
