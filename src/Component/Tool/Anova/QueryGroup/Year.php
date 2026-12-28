<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryGroup;

use App\Entity\Account;
use App\Form\Tools\Anova\AnovaData;
use Doctrine\ORM\QueryBuilder;
use LogicException;

class Year implements QueryGroupInterface
{
    public function addSelectionToQuery(QueryBuilder $queryBuilder, string $alias, string $as, string $sportAlias): void
    {
        $queryBuilder->addSelect(sprintf('YEAR(FROM_UNIXTIME(%s.time)) as %s', $alias, $as));
    }

    /**
     * @return array<int, string>
     *
     * @throws LogicException if no date range has been selected
     */
    public function loadAllGroups(Account $account, AnovaData $anovaData): array
    {
        $startYear = (int) ($anovaData->getDateFrom() ?? throw new LogicException('No start date has been selected.'))->format('Y');
        $endYear = (int) ($anovaData->getDateTo() ?? throw new LogicException('No end date has been selected.'))->format('Y');
        $years = [];

        for ($year = $startYear; $year <= $endYear; ++$year) {
            $years[$year] = (string) $year;
        }

        return $years;
    }

    public function showEmptyGroups(): bool
    {
        return true;
    }
}
