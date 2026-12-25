<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Sports;

use Runalyze\Bundle\CoreBundle\Component\Account\AccountLocalDate;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Model\Sport\SportStatistics;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelInterface;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class SportsPanelPresenter implements PanelInterface
{
    public function __construct(
        private SportRepository $sportRepository,
        private ConfigurationManager $configurationManager,
        private ClockInterface $clock,
        private TranslatorInterface $translator
    ) {}

    public function getKey(): string
    {
        return 'RunalyzePluginPanel_Sports';
    }

    public function getName(): string
    {
        return $this->translator->trans('Sports');
    }

    public function getDescription(): string
    {
        return $this->translator->trans('Summary of your activities for each sport.');
    }

    public function getTemplate(): string
    {
        return '@Sports/panel.html.twig';
    }

    public function shouldReloadAfterTraining(): bool
    {
        return true;
    }

    /**
     * @return array{
     *     week_statistics: SportStatistics,
     *     month_statistics: SportStatistics,
     *     year_statistics: SportStatistics,
     *     total_statistics: SportStatistics
     * }
     */
    public function present(Account $account, Plugin $installation): array
    {
        $today = AccountLocalDate::fromInstant($account, $this->clock->now());

        $weekStartDay = (int) $this->configurationManager->getList($account)->get('general.WEEK_START');
        $daysSinceWeekStart = ((int) $today->format('w') - $weekStartDay + 7) % 7;
        $weekStart = $today->modify(sprintf('-%d days', $daysSinceWeekStart));
        $monthStart = $today->modify('first day of this month');
        $yearStart = $today->modify('first day of January this year');

        $weekStatistics = $this->sportRepository->getSportStatisticsSince($weekStart->getTimestamp(), $account);
        $monthStatistics = $this->sportRepository->getSportStatisticsSince($monthStart->getTimestamp(), $account);
        $yearStatistics = $this->sportRepository->getSportStatisticsSince($yearStart->getTimestamp(), $account);
        $totalStatistics = $this->sportRepository->getSportStatisticsSince(null, $account);

        return [
            'week_statistics' => $weekStatistics,
            'month_statistics' => $monthStatistics,
            'year_statistics' => $yearStatistics,
            'total_statistics' => $totalStatistics,
        ];
    }
}
