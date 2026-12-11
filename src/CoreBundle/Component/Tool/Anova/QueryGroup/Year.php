<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryGroup;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Form\Tools\Anova\AnovaData;

class Year implements QueryGroupInterface
{
    public function addSelectionToQuery(QueryBuilder $queryBuilder, string $alias, string $as, string $sportAlias): void
    {
        $queryBuilder->addSelect(sprintf('YEAR(FROM_UNIXTIME(%s.time)) as %s', $alias, $as));
    }

    /**
     * @return array<int, string>
     */
    public function loadAllGroups(EntityManagerInterface $entityManager, Account $account, AnovaData $anovaData): array
    {
        $startYear = (int) $anovaData->getDateFrom()
            ->format('Y');
        $endYear = (int) $anovaData->getDateTo()
            ->format('Y');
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
