<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryGroup;

use Doctrine\ORM\QueryBuilder;
use LogicException;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Form\Tools\Anova\AnovaData;
use Symfony\Contracts\Translation\TranslatorInterface;

class Month implements QueryGroupInterface
{
    public function __construct(
        private readonly TranslatorInterface $translator
    ) {}

    public function addSelectionToQuery(QueryBuilder $queryBuilder, string $alias, string $as, string $sportAlias): void
    {
        $queryBuilder->addSelect(sprintf('MONTH(FROM_UNIXTIME(%s.time)) as %s', $alias, $as));
    }

    /**
     * @return array<int, string>
     *
     * @throws LogicException if no date range has been selected
     */
    public function loadAllGroups(Account $account, AnovaData $anovaData): array
    {
        return $this->filterMonths([
            1 => $this->translator->trans('January'),
            2 => $this->translator->trans('February'),
            3 => $this->translator->trans('March'),
            4 => $this->translator->trans('April'),
            5 => $this->translator->trans('May'),
            6 => $this->translator->trans('June'),
            7 => $this->translator->trans('July'),
            8 => $this->translator->trans('August'),
            9 => $this->translator->trans('September'),
            10 => $this->translator->trans('October'),
            11 => $this->translator->trans('November'),
            12 => $this->translator->trans('December'),
        ], $anovaData->getDateFrom() ?? throw new LogicException('No start date has been selected.'), $anovaData->getDateTo() ?? throw new LogicException('No end date has been selected.'));
    }

    /**
     * @param array<int, string> $months
     * @return array<int, string>
     */
    protected function filterMonths(array $months, \DateTime $dateFrom, \DateTime $dateTo): array
    {
        $startYear = (int) $dateFrom->format('Y');
        $endYear = (int) $dateTo->format('Y');

        if ($startYear < $endYear - 1) {
            return $months;
        }

        $startMonth = (int) $dateFrom->format('m');
        $endMonth = (int) $dateTo->format('m');

        if ($startYear === $endYear - 1) {
            return array_slice($months, $startMonth - 1, 13 - $startMonth, true)
                + array_slice($months, 0, $endMonth, true);
        }

        return array_slice($months, $startMonth - 1, $endMonth - $startMonth + 1, true);
    }

    public function showEmptyGroups(): bool
    {
        return true;
    }
}
