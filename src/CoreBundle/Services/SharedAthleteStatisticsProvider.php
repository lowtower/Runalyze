<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Repository\PluginRepository;
use Runalyze\Bundle\CoreBundle\Repository\RaceresultRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Plugins\Statistics\Wettkampf\RaceStatisticsPresenter;
use Runalyze\Plugins\Statistics\Wettkampf\RaceStatisticsSettings;
use Runalyze\Plugins\Statistics\Wettkampf\RaceYearComparison;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class SharedAthleteStatisticsProvider
{
    public function __construct(
        private PluginRepository $plugins,
        private RaceresultRepository $races,
        private ConfigurationManager $configurationManager,
        private RaceStatisticsSettings $settings,
        private TranslatorInterface $translator
    ) {}

    /**
     * @return array{totals: array<int, int>, distances: list<array{label: string, cells: array<int, array{count: int, time: string, best: bool}>}>}|null
     */
    public function getRaceYearComparison(Account $account): ?array
    {
        $installation = $this->plugins->findForAccountAndKey($account, RaceStatisticsPresenter::KEY);
        if (! $installation instanceof Plugin) {
            return null;
        }

        $configuration = $this->configurationManager->getList($account);
        $general = $configuration->getGeneral();

        return RaceYearComparison::table(
            $this->translator,
            $this->races->findForStatistics($account, $general->getMainSport(), ! $configuration->getPrivacy()->isListShowingAllActivities()),
            $this->settings->forInstallation($account, $installation)['distances'],
            $general->getDistanceUnitSystem()
        );
    }
}
