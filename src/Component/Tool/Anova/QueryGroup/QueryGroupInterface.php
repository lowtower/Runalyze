<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryGroup;

use App\Entity\Account;
use App\Form\Tools\Anova\AnovaData;
use Doctrine\ORM\QueryBuilder;

interface QueryGroupInterface
{
    public function addSelectionToQuery(QueryBuilder $queryBuilder, string $alias, string $as, string $sportAlias): void;

    /**
     * @return array<int|string, string>
     */
    public function loadAllGroups(Account $account, AnovaData $anovaData): array;

    public function showEmptyGroups(): bool;
}
