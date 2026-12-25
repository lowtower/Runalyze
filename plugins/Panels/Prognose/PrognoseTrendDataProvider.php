<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Prognose;

use Runalyze\Bundle\CoreBundle\Component\Account\AccountLocalDate;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Symfony\Component\Clock\ClockInterface;

final readonly class PrognoseTrendDataProvider
{
    public function __construct(
        private TrainingRepository $trainingRepository,
        private ConfigurationManager $configurationManager,
        private PrognoseTrendSeriesCalculator $calculator,
        private ClockInterface $clock
    ) {}

    /**
     * @return array{
     *     has_history: bool,
     *     prognosis: array<int, float>,
     *     prognosis_with_basic_endurance: array<int, float>
     * }
     */
    public function getSeries(Account $account, int $sportId, float $distance): array
    {
        $configuration = $this->configurationManager->getList($account);
        $history = $this->trainingRepository->findPrognosisTrendHistory(
            $account,
            $sportId,
            $configuration->useVO2maxCorrectionForElevation()
        );

        if ($history === []) {
            return [
                'has_history' => false,
                'prognosis' => [],
                'prognosis_with_basic_endurance' => [],
            ];
        }

        $settings = clone $configuration->getBasicEndurance();
        $settings->set('BE_PERCENTAGE_WEEK_KM', (string) min(1.0, abs($settings->getPercentageForWeeklyMileage())));

        $series = $this->calculator->calculate(
            $history,
            $distance,
            $settings,
            $configuration->getVO2maxCorrectionFactor(),
            $configuration->getVO2max()->getNumberOfDaysToConsider(),
            AccountLocalDate::fromInstant($account, $this->clock->now())->format('Y-m-d')
        );

        return [
            'has_history' => true,
            'prognosis' => $series['prognosis'],
            'prognosis_with_basic_endurance' => $series['prognosis_with_basic_endurance'],
        ];
    }
}
