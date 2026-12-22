<?php

/**
 * This file contains class::Tags
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

/**
 * Dataset key: Tags
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class Tags extends AbstractKey
{
    public const string CONCAT_TAGIDS_KEY = 'concat_tags';

    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::TAGS;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return '';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Tags');
    }

    public function requiresJoin(): bool
    {
        return true;
    }

    /**
     * @return array{column: string, join: string, field: string} array('column' => '...', 'join' => 'LEFT JOIN ...', 'field' => '`x`.`y`)
     */
    public function joinDefinition(string $tablePrefix): array
    {
        return [
            'column' => self::CONCAT_TAGIDS_KEY,
            'join' => 'LEFT JOIN `' . $tablePrefix . 'activity_tag` AS `atag` ON `t`.`id` = `atag`.activityid',
            'field' => "GROUP_CONCAT(`atag`.`tagid` SEPARATOR ',') AS `" . self::CONCAT_TAGIDS_KEY . '`',
        ];
    }

    /**
     * Get string to display this dataset value
     */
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

    /**
     * @codeCoverageIgnore
     */
    public function cssClass(): string
    {
        return 'small';
    }
}
