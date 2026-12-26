<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryValue;

use App\Component\Configuration\UnitSystem;
use App\Component\Unit\LinearUnit;
use Doctrine\ORM\QueryBuilder;

class Vo2max extends AbstractOneColumnValue
{
    public function addSelectionToQuery(QueryBuilder $queryBuilder, string $alias, string $as): void
    {
        parent::addSelectionToQuery($queryBuilder, $alias, $as);

        $queryBuilder->andWhere(sprintf('%s.%s = 1', $alias, 'useVO2max'));
    }

    protected function getColumn(): string
    {
        return 'vo2max';
    }

    public function getValueUnit(UnitSystem $unitSystem): LinearUnit
    {
        return $unitSystem->getVO2maxUnit();
    }
}
