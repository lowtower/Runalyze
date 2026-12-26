<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\CellTemplate;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class Route extends AbstractDatasetColumn
{
    private const int DEFAULT_CUT = 20;

    public const string ROUTE_NAME_KEY = 'route_name';

    public function joinDefinition(string $tablePrefix): array
    {
        return [
            'alias' => self::ROUTE_NAME_KEY,
            'join' => 'LEFT JOIN `' . $tablePrefix . 'route` AS `route` ON `t`.`routeid` = `route`.id',
            'field' => '`route`.`name` AS `' . self::ROUTE_NAME_KEY . '`',
        ];
    }

    public function label(): string
    {
        return $this->translator->trans('Route');
    }

    public function description(): string
    {
        return sprintf(
            $this->translator->trans('Route names are automatically cut after %u characters.'),
            self::DEFAULT_CUT
        );
    }

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        if ($context->areRouteNamesVisible() && $context->hasData(self::ROUTE_NAME_KEY) && $context->data(self::ROUTE_NAME_KEY) != '') {
            return CellTemplate::shortened(
                $context->data(self::ROUTE_NAME_KEY),
                self::DEFAULT_CUT
            );
        }

        return '';
    }

    public function cssClass(): string
    {
        return 'small l';
    }
}
