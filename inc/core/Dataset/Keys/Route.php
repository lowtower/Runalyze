<?php

/**
 * This file contains class::Route
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;

/**
 * Dataset key: Route
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class Route extends AbstractKey
{
    public const int DEFAULT_CUT = 20;

    public const string ROUTE_NAME_KEY = 'route_name';

    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::ROUTE;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return '';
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
            'column' => self::ROUTE_NAME_KEY,
            'join' => 'LEFT JOIN `' . $tablePrefix . 'route` AS `route` ON `t`.`routeid` = `route`.id',
            'field' => '`route`.`name` AS `' . self::ROUTE_NAME_KEY . '`',
        ];
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Route');
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return sprintf(
            $this->translator->trans('Route names are automatically cut after %u characters.'),
            self::DEFAULT_CUT
        );
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        if ($context->areRouteNamesVisible() && $context->hasData(self::ROUTE_NAME_KEY) && $context->data(self::ROUTE_NAME_KEY) != '') {
            return TooltipRenderer::shorten(
                $context->data(self::ROUTE_NAME_KEY),
                self::DEFAULT_CUT
            );
        }

        return '';
    }

    /**
     * @codeCoverageIgnore
     */
    public function cssClass(): string
    {
        return 'small l';
    }
}
