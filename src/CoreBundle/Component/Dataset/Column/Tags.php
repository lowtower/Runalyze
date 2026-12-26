<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class Tags extends AbstractDatasetColumn
{
    public const string CONCAT_TAGIDS_KEY = 'concat_tags';

    public function label(): string
    {
        return $this->translator->trans('Tags');
    }

    public function joinDefinition(string $tablePrefix): array
    {
        return [
            'alias' => self::CONCAT_TAGIDS_KEY,
            'join' => 'LEFT JOIN `' . $tablePrefix . 'activity_tag` AS `atag` ON `t`.`id` = `atag`.activityid',
            'field' => "GROUP_CONCAT(`atag`.`tagid` SEPARATOR ',') AS `" . self::CONCAT_TAGIDS_KEY . '`',
        ];
    }

    public function stringFor(DatasetContext $context): string
    {
        $string = '';

        if ($context->hasData(self::CONCAT_TAGIDS_KEY) && $context->data(self::CONCAT_TAGIDS_KEY) != '') {
            $ids = explode(',', $context->data(self::CONCAT_TAGIDS_KEY));
            $metadata = $context->metadata();

            foreach (array_unique($ids) as $id) {
                $string .= '#' . htmlspecialchars($metadata->tag((int) $id)->tag()) . ' ';
            }
        }

        return $string;
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
