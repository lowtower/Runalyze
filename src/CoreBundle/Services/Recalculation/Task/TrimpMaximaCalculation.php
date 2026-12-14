<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Recalculation\Task;

use DateTimeImmutable;
use DateTimeZone;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationUpdater;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\RecalculationTaskInterface;
use Runalyze\Calculation\Performance\MaximumCalculator;
use Runalyze\Parameter\Application\Timezone;
use Runalyze\Sports\Performance\Model\TsbModel;

class TrimpMaximaCalculation implements RecalculationTaskInterface
{
    use AccountAwareTaskTrait;

    public function __construct(
        private readonly TrainingRepository $trainingRepository,
        private readonly ConfigurationManager $configurationManager,
        private readonly ConfigurationUpdater $configurationUpdater
    ) {}

    public function run(): void
    {
        if ($this->Account === null) {
            return;
        }

        $configuration = $this->configurationManager->getList($this->Account);
        $timezone = new DateTimeZone('UTC');
        $localToday = new DateTimeImmutable('now', new DateTimeZone(Timezone::getFullNameByEnum($this->Account->getTimezone())));
        $today = new DateTimeImmutable($localToday->format('Y-m-d'), $timezone);
        $data = [];

        foreach ($this->trainingRepository->findDailyTrimpForAccount($this->Account) as $row) {
            $day = new DateTimeImmutable($row['day'], $timezone);
            $data[(int) $today->diff($day)->format('%r%a')] = $row['trimp'];
        }

        $calculator = new MaximumCalculator(
            static fn (array $trimp): TsbModel => new TsbModel(
                $trimp,
                (int) $configuration->get('trimp.CTL_DAYS'),
                (int) $configuration->get('trimp.ATL_DAYS')
            ),
            $data
        );

        $this->configurationUpdater->updateMaximalCtl($this->Account, $calculator->maxFitness());
        $this->configurationUpdater->updateMaximalAtl($this->Account, $calculator->maxFatigue());
        $this->configurationUpdater->updateMaximalTrimp($this->Account, $calculator->maxTrimp());
    }

    public function getOrder(): int
    {
        return 5;
    }
}
