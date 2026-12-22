<?php

/**
 * This file contains class::MainEquipment
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchLink;

/**
 * Dataset key: Main Equipment
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class MainEquipment extends AbstractEquipment
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::MAIN_EQUIPMENT;
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Main Equipment');
    }

    /**
     * @codeCoverageIgnore
     */
    public function shortLabel(): string
    {
        return $this->translator->trans('Equipment');
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return $this->translator->trans('You can choose a main equipment type for each sport in your sport configuration. '
                . 'Equipment objects of this type will be shown with their names.');
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        if ($context->hasData(parent::CONCAT_EQUIPMENT_KEY) && $context->data(parent::CONCAT_EQUIPMENT_KEY) != '') {
            $ids = explode(',', $context->data(parent::CONCAT_EQUIPMENT_KEY));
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

    /**
     * @codeCoverageIgnore
     */
    public function cssClass(): string
    {
        return 'small nowrap';
    }
}
