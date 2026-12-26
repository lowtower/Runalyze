<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\CellTemplate;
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

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        if ($context->hasData(self::CONCAT_EQUIPMENT_KEY) && $context->data(self::CONCAT_EQUIPMENT_KEY) != '') {
            $ids = explode(',', $context->data(self::CONCAT_EQUIPMENT_KEY));
            $metadata = $context->metadata();
            $mainTypeID = $context->sport()
                ->mainEquipmentTypeId;
            $entries = [];

            foreach (array_unique($ids) as $id) {
                $Equipment = $metadata->equipment((int) $id);

                if ($Equipment->typeId === $mainTypeID) {
                    $entries[] = [
                        'text' => $Equipment->name,
                        'url' => SearchLink::urlFor('equipmentid', (int) $id),
                    ];
                }
            }

            return $context->isShared() ? implode(', ', array_column($entries, 'text')) : new CellTemplate('dataset/column/search_links.html.twig', [
                'entries' => $entries,
            ]);
        }

        return '';
    }

    public function cssClass(): string
    {
        return 'small nowrap';
    }
}
