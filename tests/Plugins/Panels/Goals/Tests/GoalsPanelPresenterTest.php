<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Goals\Tests;

use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\General;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\PluginConfigurationStorageInterface;
use Runalyze\Plugins\Panels\Goals\GoalsPanelPresenter;
use Runalyze\Plugins\Panels\Goals\GoalsProgressCalculator;
use Runalyze\Plugins\Panels\Goals\GoalsTimeRangeProvider;
use Runalyze\Plugins\Panels\Goals\GoalsTrainingDataProvider;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

#[Group('plugin')]
final class GoalsPanelPresenterTest extends TestCase
{
    public function testBuildsAllFiveRangesWithDefaultSettings(): void
    {
        $account = $this->account(12);
        $repository = $this->createMock(TrainingRepository::class);
        $repository->expects($this->exactly(5))
            ->method('findTrainingTotalsSince')
            ->willReturn([
                'activity_count' => 2,
                'distance_sum' => 10.0,
            ]);

        $result = $this->presenter($repository)->present($account, $this->installation($account));

        $this->assertSame(['woche', 'mon', 'hj', 'saison', 'jahr'], array_column($result['ranges'], 'key'));
        $this->assertTrue($result['show_details']);
        $this->assertSame('Week', $result['ranges'][0]['name']);
        $this->assertSame('16.11.2026', $result['ranges'][0]['start']);
        $this->assertSame('22.11.2026', $result['ranges'][0]['end']);
        $this->assertSame(7, $result['ranges'][0]['duration_days']);
        $this->assertSame('Current', $result['ranges'][0]['rows'][0]['name']);
        $this->assertNotContains('Goal', array_column($result['ranges'][0]['rows'], 'name'));
    }

    public function testUsesTheExplicitAccountsCalendarDateAcrossTheInternationalDateLine(): void
    {
        $auckland = $this->account(12, 'Pacific/Auckland');
        $losAngeles = $this->account(13, 'America/Los_Angeles');
        $repository = $this->createMock(TrainingRepository::class);
        $repository->expects($this->exactly(2))
            ->method('findTrainingTotalsSince')
            ->willReturnCallback(static function (Account $account, int $sportId, int $start) use ($auckland, $losAngeles): array {
                self::assertSame(7, $sportId);
                self::assertContains($account, [$auckland, $losAngeles]);
                self::assertSame(
                    $account === $auckland ? strtotime('2026-11-23 00:00:00 UTC') : strtotime('2026-11-16 00:00:00 UTC'),
                    $start
                );

                return [
                    'activity_count' => 0,
                    'distance_sum' => 0.0,
                ];
            });
        $presenter = $this->presenter($repository, [
            'ziel_show_mon' => '0',
            'ziel_show_hj' => '0',
            'ziel_show_saison' => '0',
            'ziel_show_jahr' => '0',
        ], clock: new MockClock('2026-11-22 12:00:00 UTC'));

        foreach ([
            [$auckland, '23.11.2026', '29.11.2026'],
            [$losAngeles, '16.11.2026', '22.11.2026'],
        ] as [$account, $start, $end]) {
            $installation = $this->installation($account);
            $configuration = $presenter->getConfigurationData($account, $installation);
            $result = $presenter->present($account, $installation);

            $this->assertSame($start, $configuration['ranges'][0]['start']);
            $this->assertSame($end, $configuration['ranges'][0]['end']);
            $this->assertSame($start, $result['ranges'][0]['start']);
            $this->assertSame($end, $result['ranges'][0]['end']);
            $this->assertSame(7, $result['ranges'][0]['duration_days']);
        }
    }

    public function testHonorsVisibilityGoalAndDetailsPreferences(): void
    {
        $account = $this->account(12);
        $repository = $this->createMock(TrainingRepository::class);
        $repository->expects($this->once())
            ->method('findTrainingTotalsSince')
            ->with($account, 7, strtotime('2026-11-22 00:00:00 UTC'))
            ->willReturn([
                'activity_count' => 0,
                'distance_sum' => 0.0,
            ]);

        $settings = [
            'ziel_show_woche' => '1',
            'ziel_woche' => '100',
            'ziel_show_mon' => '0',
            'ziel_show_hj' => '0',
            'ziel_show_saison' => '0',
            'ziel_show_jahr' => '0',
            'details' => '0',
        ];

        $result = $this->presenter($repository, $settings, false)
            ->present($account, $this->installation($account));

        $this->assertFalse($result['show_details']);
        $this->assertSame(['woche'], array_column($result['ranges'], 'key'));
        $this->assertSame('22.11.2026', $result['ranges'][0]['start']);
        $this->assertSame(['Goal', '6 days left', 'Me', 'Pace&nbsp;Bunny'], array_column($result['ranges'][0]['rows'], 'name'));
    }

    public function testNonFiniteStoredGoalIsIgnored(): void
    {
        $account = $this->account(12);
        $repository = $this->createMock(TrainingRepository::class);
        $repository->expects($this->once())
            ->method('findTrainingTotalsSince')
            ->willReturn([
                'activity_count' => 0,
                'distance_sum' => 0.0,
            ]);
        $presenter = $this->presenter($repository, [
            'ziel_woche' => '1e999',
            'ziel_show_mon' => '0',
            'ziel_show_hj' => '0',
            'ziel_show_saison' => '0',
            'ziel_show_jahr' => '0',
        ]);

        $installation = $this->installation($account);
        $this->assertSame(0, $presenter->getConfigurationData($account, $installation)['ranges'][0]['goal']);
        $result = $presenter->present($account, $installation);
        $this->assertSame(['woche'], array_column($result['ranges'], 'key'));
        $this->assertSame([], $result['ranges'][0]['rows']);
    }

    public function testRejectsInstallationFromAnotherAccountWithoutReadingConfiguration(): void
    {
        $storage = $this->createMock(PluginConfigurationStorageInterface::class);
        $storage->expects($this->never())->method('loadForPlugins');

        $this->expectException(InvalidArgumentException::class);

        $this->presenter(null, [], true, $storage)
            ->present($this->account(12), $this->installation($this->account(13)));
    }

    public function testRejectsInactivePanelWithoutQueryingTraining(): void
    {
        $repository = $this->createMock(TrainingRepository::class);
        $repository->expects($this->never())->method('findTrainingTotalsSince');

        $this->expectException(InvalidArgumentException::class);

        $account = $this->account(12);
        $this->presenter($repository)->present($account, $this->installation($account, true));
    }

    public function testExposesTheStableKeyAndTemplate(): void
    {
        $presenter = $this->presenter();

        $this->assertSame('RunalyzePluginPanel_Ziele', $presenter->getKey());
        $this->assertSame('@Goals/panel.html.twig', $presenter->getTemplate());
        $this->assertTrue($presenter->shouldReloadAfterTraining());
    }

    public function testConfigurationExposesExistingGoalsAndVisibility(): void
    {
        $account = $this->account(12);
        $presenter = $this->presenter(null, [
            'ziel_woche' => '120',
            'ziel_show_mon' => '0',
            'details' => '0',
        ]);

        $configuration = $presenter->getConfigurationData($account, $this->installation($account, true));

        $this->assertSame('Goals', $presenter->getName());
        $this->assertSame('@Goals/configuration.html.twig', $presenter->getConfigurationTemplate());
        $this->assertSame(['woche', 'mon', 'hj', 'saison', 'jahr'], array_column($configuration['ranges'], 'key'));
        $this->assertSame(120, $configuration['ranges'][0]['goal']);
        $this->assertTrue($configuration['ranges'][0]['show']);
        $this->assertFalse($configuration['ranges'][1]['show']);
        $this->assertSame(0, $configuration['ranges'][1]['goal']);
        $this->assertFalse($configuration['show_details']);
        $this->assertSame(0, $configuration['active']);
    }

    public function testConfigurationRejectsAnotherAccountsInstallation(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->presenter()->getConfigurationData(
            $this->account(12),
            $this->installation($this->account(13))
        );
    }

    public function testConfigurationUpdatesStoredGoalsAndUncheckedCheckboxes(): void
    {
        $account = $this->account(12);
        $stored = [
            'ziel_woche' => '10',
            'details' => '1',
        ];
        $writes = [];

        $storage = $this->createStub(PluginConfigurationStorageInterface::class);
        $storage->method('loadForPlugins')->willReturn([
            5 => $stored,
        ]);
        $storage->method('insert')->willReturnCallback(
            static function (int $id, string $key, string $value) use (&$writes): void {
                self::assertSame(5, $id);
                $writes[$key] = ['insert', $value];
            }
        );
        $storage->method('update')->willReturnCallback(
            static function (int $id, string $key, string $value) use (&$writes): void {
                self::assertSame(5, $id);
                $writes[$key] = ['update', $value];
            }
        );

        $this->presenter(null, [], true, $storage)->updateConfiguration(
            $account,
            $this->installation($account, true),
            [
                'edit' => 'true',
                'ziel_show_woche' => '1',
                'ziel_woche' => '120',
                'ziel_mon' => '25',
                'ziel_hj' => 'not-a-number',
            ]
        );

        $this->assertSame(['update', '120'], $writes['ziel_woche']);
        $this->assertSame(['insert', '25'], $writes['ziel_mon']);
        $this->assertArrayNotHasKey('ziel_hj', $writes);
        $this->assertSame(['update', '0'], $writes['details']);
        $this->assertSame(['insert', '1'], $writes['ziel_show_woche']);
        $this->assertSame(['insert', '0'], $writes['ziel_show_mon']);
        $this->assertSame(['insert', '0'], $writes['ziel_show_jahr']);
    }

    public function testConfigurationIgnoresRequestsWithoutEditMarker(): void
    {
        $account = $this->account(12);
        $storage = $this->createMock(PluginConfigurationStorageInterface::class);
        $storage->expects($this->never())->method('insert');
        $storage->expects($this->never())->method('update');

        $this->presenter(null, [], true, $storage)->updateConfiguration(
            $account,
            $this->installation($account),
            [
                'ziel_woche' => '900',
            ]
        );
    }

    public function testConfigurationUpdateRejectsAnotherAccountsInstallation(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->presenter()->updateConfiguration(
            $this->account(12),
            $this->installation($this->account(13)),
            [
                'edit' => 'true',
                'ziel_woche' => '200',
            ]
        );
    }

    /**
     * @param array<string, string> $settings
     */
    private function presenter(
        ?TrainingRepository $repository = null,
        array $settings = [],
        bool $mondayStart = true,
        ?PluginConfigurationStorageInterface $storage = null,
        ?ClockInterface $clock = null
    ): GoalsPanelPresenter {
        $repository ??= $this->createStub(TrainingRepository::class);
        if (! $storage instanceof \Runalyze\Bundle\CoreBundle\Services\PluginConfigurationStorageInterface) {
            $storage = $this->createStub(PluginConfigurationStorageInterface::class);
            $storage->method('loadForPlugins')->willReturn([
                5 => $settings,
            ]);
        }

        $general = $this->createStub(General::class);
        $general->method('getRunningSport')->willReturn(7);

        $configurationList = $this->createStub(RunalyzeConfigurationList::class);
        $configurationList->method('getGeneral')->willReturn($general);
        $configurationList->method('get')->willReturn($mondayStart ? '1' : '0');

        $configuration = $this->createStub(ConfigurationManager::class);
        $configuration->method('getList')->willReturn($configurationList);

        $clock ??= new MockClock('2026-11-22 12:00:00 UTC');

        return new GoalsPanelPresenter(new GoalsTimeRangeProvider(new \Runalyze\Tests\Fake\FakeTranslator()), new GoalsTrainingDataProvider($repository), new GoalsProgressCalculator(new \Runalyze\Tests\Fake\FakeTranslator()), $configuration, $storage, $clock, new \Runalyze\Tests\Fake\FakeTranslator());
    }

    private function account(int $id, string $timezone = 'UTC'): Account
    {
        $account = $this->createStub(Account::class);
        $account->method('getId')->willReturn($id);
        $account->method('getDateTimeZone')->willReturnCallback(static fn (): DateTimeZone => new DateTimeZone($timezone));

        return $account;
    }

    private function installation(Account $account, bool $inactive = false): Plugin
    {
        $installation = $this->createStub(Plugin::class);
        $installation->method('getId')->willReturn(5);
        $installation->method('getAccount')->willReturn($account);
        $installation->method('getKey')->willReturn('RunalyzePluginPanel_Ziele');
        $installation->method('isPanel')->willReturn(true);
        $installation->method('isInactive')->willReturn($inactive);
        $installation->method('getActive')->willReturn($inactive ? Plugin::STATE_INACTIVE : Plugin::STATE_ACTIVE);

        return $installation;
    }
}
