<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Recalculation\Task;

use DateTimeImmutable;
use Runalyze\Bundle\CoreBundle\Component\Account\AccountLocalDate;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationUpdater;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\RecalculationTaskInterface;
use Runalyze\Sports\Performance\Model\TsbModel;
use Symfony\Component\Clock\ClockInterface;

class TrimpMaximaCalculation implements RecalculationTaskInterface
{
    use AccountAwareTaskTrait;

    public function __construct(
        private readonly TrainingRepository $trainingRepository,
        private readonly ConfigurationManager $configurationManager,
        private readonly ConfigurationUpdater $configurationUpdater,
        private readonly ClockInterface $clock
    ) {}

    public function run(): void
    {
        if (! $this->Account instanceof Account) {
            return;
        }

        $configuration = $this->configurationManager->getList($this->Account);
        $today = AccountLocalDate::fromInstant($this->Account, $this->clock->now());
        $data = [];

        foreach ($this->trainingRepository->findDailyTrimpForAccount($this->Account) as $row) {
            $day = new DateTimeImmutable($row['day'], $today->getTimezone());
            $data[(int) $today->diff($day)->format('%r%a')] = $row['trimp'];
        }

        $model = new TsbModel(
            $data,
            (int) $configuration->get('trimp.CTL_DAYS'),
            (int) $configuration->get('trimp.ATL_DAYS')
        );
        $model->calculate();

        $this->configurationUpdater->updateMaximalCtl($this->Account, $model->maxFitness());
        $this->configurationUpdater->updateMaximalAtl($this->Account, $model->maxFatigue());
        $this->configurationUpdater->updateMaximalTrimp($this->Account, $data === [] ? 0 : (int) round(max($data)));
    }

    public function getOrder(): int
    {
        return 5;
    }
}
