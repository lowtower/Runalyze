<?php

namespace Runalyze\Bundle\CoreBundle\Model\Sport;

use Runalyze\Bundle\CoreBundle\Entity\Sport;

class SportStatistics
{
    /**
     * @var SportStatistic[]
     */
    protected $Sports = [];

    /**
     * @param array<array{0: Sport, num: int|numeric-string, count_distance: int|numeric-string|null, distance: float|int|numeric-string|null, time_in_s: float|int|numeric-string|null}> $queryResult
     */
    public function __construct(
        protected \DateTimeImmutable $StartDate,
        array $queryResult
    ) {
        foreach ($queryResult as $row) {
            $sport = $row[0];

            $sportStatistic = new SportStatistic($sport);
            $sportStatistic->setNumberOfActivities((int) $row['num'], $row['count_distance'] === null ? null : (int) $row['count_distance']);
            $sportStatistic->setTotalDistance($row['distance'] === null ? null : (float) $row['distance']);
            $sportStatistic->setTotalDuration($row['time_in_s'] === null ? null : (float) $row['time_in_s']);

            $this->Sports[(string) $sport->getId()] = $sportStatistic;
        }
    }

    public function getStartDate(): \DateTimeImmutable
    {
        return $this->StartDate;
    }

    /**
     * @return SportStatistic[]
     */
    public function getStatistics(): array
    {
        return $this->Sports;
    }

    public function hasStatisticFor(Sport $sport): bool
    {
        return isset($this->Sports[(string) $sport->getId()]);
    }

    public function getStatisticFor(Sport $sport): SportStatistic
    {
        if ($this->hasStatisticFor($sport)) {
            return $this->Sports[(string) $sport->getId()];
        }

        return new SportStatistic($sport);
    }

    public function getCount(): int
    {
        return count($this->Sports);
    }
}
