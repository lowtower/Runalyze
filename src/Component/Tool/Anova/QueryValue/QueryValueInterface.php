<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryValue;

use App\Component\Configuration\UnitSystem;
use App\Component\Unit\UnitInterface;
use Doctrine\ORM\QueryBuilder;

interface QueryValueInterface
{
    public function addSelectionToQuery(QueryBuilder $queryBuilder, string $alias, string $as): void;

    public function getValueUnit(UnitSystem $unitSystem): UnitInterface;
}
