<?php

/**
 * This file contains class::CompleteEquipment
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

/**
 * Dataset key: Complete Equipment
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class CompleteEquipment extends AbstractEquipment
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::COMPLETE_EQUIPMENT;
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Complete equipment');
    }

    /**
     * @codeCoverageIgnore
     */
    public function shortLabel(): string
    {
        return '';
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return $this->translator->trans('Your complete equipment is shown as icon with tooltip.');
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        if ($context->hasData(parent::CONCAT_EQUIPMENT_KEY) && $context->data(parent::CONCAT_EQUIPMENT_KEY) != '') {
            $ids = explode(',', $context->data(parent::CONCAT_EQUIPMENT_KEY));
            $metadata = $context->metadata();
            $names = [];

            foreach (array_unique($ids) as $id) {
                $names[] = $metadata->equipment((int) $id)->name();
            }

            $Icon = new \Runalyze\View\Icon('fa-cubes');
            $Icon->setTooltip(implode(', ', $names));

            return $Icon->code();
        }

        return '';
    }
}
