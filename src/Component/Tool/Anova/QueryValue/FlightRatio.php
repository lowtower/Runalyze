<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryValue;

use App\Component\Configuration\UnitSystem;
use App\Component\Unit\LinearUnit;
use Doctrine\ORM\QueryBuilder;

class FlightRatio implements QueryValueInterface
{
    public function addSelectionToQuery(QueryBuilder $queryBuilder, string $alias, string $as): void
    {
        $queryBuilder
            ->addSelect(sprintf('(1 - %s.cadence * %s.groundcontact / 30000) as %s', $alias, $alias, $as))
            ->andWhere(sprintf('%s.cadence IS NOT NULL', $alias))
            ->andWhere(sprintf('%s.groundcontact IS NOT NULL', $alias));
    }

    public function getValueUnit(UnitSystem $unitSystem): LinearUnit
    {
        return new LinearUnit('%', 100, 1);
    }
}
