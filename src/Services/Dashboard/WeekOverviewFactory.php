<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Component\Account\AccountLocalDate;
use App\Component\Date\LocalTime;
use App\Entity\Account;
use App\Repository\SportRepository;
use App\Repository\TrainingRepository;
use App\Services\Configuration\ConfigurationManager;
use DateInvalidTimeZoneException;
use Symfony\Component\Clock\ClockInterface;

final readonly class WeekOverviewFactory
{
    public function __construct(
        private TrainingRepository $trainingRepository,
        private SportRepository $sportRepository,
        private ConfigurationManager $configurationManager,
        private DistanceGoals $goals,
        private ClockInterface $clock
    ) {}

    /**
     * @param ?int $timestamp any time of the requested week, null for the current week
     *
     * @throws DateInvalidTimeZoneException if the timezone of the account is unavailable
     */
    public function create(Account $account, ?int $timestamp = null): WeekOverview
    {
        $general = $this->configurationManager->getList($account)->getGeneral();
        $today = new LocalTime(AccountLocalDate::fromInstant($account, $this->clock->now())->getTimestamp());
        $day = $timestamp === null ? $today : new LocalTime($timestamp);
        $start = $day->startOfWeek($general->getWeekStart());
        $end = $day->endOfWeek($general->getWeekStart());
        $goal = $this->goals->weekly($account);
        $sportId = $goal === null ? $general->getMainSport() : $general->getRunningSport();
        $sport = $this->sportRepository->findOneBy([
            'id' => $sportId,
            'account' => $account,
        ]);

        return new WeekOverview(
            $start,
            $end,
            $today,
            $this->trainingRepository->findSummariesBetween($account, $start->getTimestamp(), $end->getTimestamp() + 1),
            $sportId,
            $sport?->getName() ?? '',
            $goal
        );
    }
}
