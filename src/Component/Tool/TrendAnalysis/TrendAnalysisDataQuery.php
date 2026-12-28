<?php

namespace App\Component\Tool\TrendAnalysis;

use App\Component\Configuration\UnitSystem;
use App\Component\Tool\Anova\QueryValue\QueryValueInterface;
use App\Component\Tool\Anova\QueryValue\QueryValues;
use App\Component\Unit\UnitInterface;
use App\Entity\Account;
use App\Entity\Sport;
use App\Entity\Type;
use App\Form\Tools\TrendAnalysis\TrendAnalysisData;
use App\Repository\TrainingRepository;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use InvalidArgumentException;

class TrendAnalysisDataQuery
{
    protected QueryValueInterface $QueryValue;

    /**
     * @var array<int, int|float>
     */
    protected array $Values = [];

    /**
     * @throws InvalidArgumentException if no value has been selected
     */
    public function __construct(
        protected TrendAnalysisData $TrendAnalysisData
    ) {
        $this->QueryValue = QueryValues::get($this->TrendAnalysisData->getValueToLookAt() ?? throw new InvalidArgumentException('No value to look at has been selected.'));
    }

    public function getValueUnit(UnitSystem $unitSystem): UnitInterface
    {
        $sports = $this->TrendAnalysisData->getSport();

        if (count($sports) === 1) {
            $unitSystem->setPaceUnitFromSport(array_shift($sports));
        }

        return $this->QueryValue->getValueUnit($unitSystem);
    }

    /**
     * @return array<int, int|float>
     */
    public function getResults(TrainingRepository $trainingRepository, Account $account, UnitSystem $unitSystem): array
    {
        $unit = $this->getValueUnit($unitSystem);
        $iterator = $this->buildQuery($trainingRepository, $account)
            ->toIterable([], AbstractQuery::HYDRATE_ARRAY);

        foreach ($iterator as $row) {
            $this->Values[(int) $row['time']] = $unit->fromBaseUnit((float) $row['value']);
        }

        return $this->Values;
    }

    /**
     * @return Query<*, *>
     */
    protected function buildQuery(TrainingRepository $trainingRepository, Account $account): Query
    {
        $queryBuilder = $trainingRepository->createQueryBuilder('t')
            ->select('t.time')
            ->andWhere('t.account = :account')
            ->andWhere('t.time BETWEEN :startTime and :endTime')
            ->join('t.sport', 's')
            ->setParameter('account', $account->getId())
            ->setParameter('startTime', $this->TrendAnalysisData->getDateFromTimestamp())
            ->setParameter('endTime', $this->TrendAnalysisData->getDateToTimestamp());

        $this->addSportConditionToQuery($queryBuilder);
        $this->addTypeConditionToQuery($queryBuilder);
        $this->QueryValue->addSelectionToQuery($queryBuilder, 't', 'value');

        return $queryBuilder->getQuery();
    }

    protected function addSportConditionToQuery(QueryBuilder $queryBuilder): void
    {
        $queryBuilder->andWhere($queryBuilder->expr()->in('t.sport', ':sports'));
        $queryBuilder->setParameter(':sports', array_map(fn (Sport $sport): ?int => $sport->getId(), $this->TrendAnalysisData->getSport()));
    }

    protected function addTypeConditionToQuery(QueryBuilder $queryBuilder): void
    {
        $types = $this->TrendAnalysisData->getType();

        if ($types !== []) {
            $queryBuilder->andWhere($queryBuilder->expr()->in('t.type', ':types'));
            $queryBuilder->setParameter(':types', array_map(fn (Type $type): ?int => $type->getId(), $types));
        }
    }
}
