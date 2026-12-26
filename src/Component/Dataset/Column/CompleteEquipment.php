<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\CellTemplate;
use App\Component\Dataset\DatasetContext;

final class CompleteEquipment extends AbstractEquipment
{
    public function label(): string
    {
        return $this->translator->trans('Complete equipment');
    }

    public function shortLabel(): string
    {
        return '';
    }

    public function description(): string
    {
        return $this->translator->trans('Your complete equipment is shown as icon with tooltip.');
    }

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        if ($context->hasData(self::CONCAT_EQUIPMENT_KEY) && $context->data(self::CONCAT_EQUIPMENT_KEY) != '') {
            $ids = explode(',', $context->data(self::CONCAT_EQUIPMENT_KEY));
            $metadata = $context->metadata();
            $names = [];

            foreach (array_unique($ids) as $id) {
                $names[] = $metadata->equipment((int) $id)->name;
            }

            return CellTemplate::icon('fa-cubes', implode(', ', $names));
        }

        return '';
    }
}
