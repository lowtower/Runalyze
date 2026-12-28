<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Component\Date\LocalTime;
use App\Entity\Account;
use App\Repository\TrainingRepository;

final readonly class MonthOverviewFactory
{
    private const int NUMBER_OF_MONTHS = 12;

    public function __construct(
        private TrainingRepository $trainingRepository,
        private DistanceGoals $goals
    ) {}

    /**
     * The current month belongs to the current week, otherwise the month in which the week starts.
     */
    public function createForWeek(Account $account, WeekOverview $week): MonthOverview
    {
        $goal = $this->goals->monthly($account);
        $selected = ($week->isCurrent() ? $week->today : $week->start)->startOfMonth();
        $months = array_map(
            static fn (int $offset): LocalTime => $selected->setDate((int) $selected->format('Y'), (int) $selected->format('n') - $offset, 1),
            range(self::NUMBER_OF_MONTHS - 1, 0)
        );
        $distances = $this->trainingRepository->findMonthlyDistances(
            $account,
            $goal->sportId,
            $months[0]->getTimestamp(),
            $selected->endOfMonth()->getTimestamp() + 1
        );

        return new MonthOverview(
            array_map(static fn (LocalTime $month): MonthDistance => new MonthDistance($month, $distances[$month->format('Y-m')] ?? 0.0), $months),
            $week->today,
            $goal
        );
    }
}
