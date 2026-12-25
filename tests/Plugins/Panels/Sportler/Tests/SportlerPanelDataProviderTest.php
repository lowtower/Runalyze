<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Sportler\Tests;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeightUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin as PluginInstallation;
use Runalyze\Bundle\CoreBundle\Entity\User;
use Runalyze\Bundle\CoreBundle\Repository\UserRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\PluginConfigurationStorageInterface;
use Runalyze\Plugins\Panels\Sportler\SportlerPanelDataProvider;
use Runalyze\Plugins\Panels\Sportler\SportlerPanelPresenter;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('plugin')]
final class SportlerPanelDataProviderTest extends TestCase
{
    public function testLoadsLatestValuesAndHistoriesUsingConfiguredPointLimit(): void
    {
        $account = $this->createAccount(7);
        $installation = $this->createInstallation($account, 17);
        $latest = new User()
            ->setAccount($account)
            ->setTime(1234)
            ->setWeight(68.4)
            ->setPulseRest(48)
            ->setPulseMax(185)
            ->setFat(14.5)
            ->setWater(58.2)
            ->setMuscles(41.3);

        $repository = $this->createMock(UserRepository::class);
        $repository->expects($this->once())->method('getLatestEntryFor')->with($account)->willReturn($latest);
        $repository->expects($this->once())->method('findWeightHistoryFor')->with($account, 12)->willReturn([
            [
                'time' => 200,
                'weight' => 68.5,
                'pulseRest' => 49,
            ],
            [
                'time' => 100,
                'weight' => 68.4,
                'pulseRest' => 48,
            ],
        ]);
        $repository->expects($this->once())->method('findBodyCompositionHistoryFor')->with($account, 12)->willReturn([
            [
                'time' => 200,
                'fat' => 15.0,
                'water' => 58.0,
                'muscles' => 41.0,
            ],
            [
                'time' => 100,
                'fat' => 14.5,
                'water' => 58.2,
                'muscles' => 41.3,
            ],
        ]);

        $provider = $this->createProvider($repository, [
            17 => [
                'wunschgewicht' => '72',
                'plot_points' => '12',
                'plot_timerange' => '0',
            ],
        ]);

        $data = $provider->getData($account, $installation);

        $this->assertSame([100, 200], array_column($data['weightHistory'], 'time'));
        $this->assertSame([100, 200], array_column($data['bodyCompositionHistory'], 'time'));
        $this->assertSame(17, $data['pluginId']);
        $this->assertFalse($data['isHidden']);
        $this->assertSame([
            'desiredWeight' => 72,
            'plotPoints' => 12,
            'plotTimerange' => 0,
        ], $data['configuration']);
        $this->assertSame([
            'weight' => 68.4,
            'pulseRest' => 48,
            'pulseMax' => 185,
            'fat' => 14.5,
            'water' => 58.2,
            'muscles' => 41.3,
        ], $data['latest']);
    }

    public function testLoadsHistoriesUsingConfiguredTimeRange(): void
    {
        $account = $this->createAccount(7);
        $installation = $this->createInstallation($account, 17);

        $repository = $this->createMock(UserRepository::class);
        $repository->method('getLatestEntryFor')->willReturn(null);
        $repository->expects($this->once())->method('findWeightHistorySince')->with($account, 2000000 - 30 * 86400)->willReturn([]);
        $repository->expects($this->once())->method('findBodyCompositionHistorySince')->with($account, 2000000 - 30 * 86400)->willReturn([]);

        $provider = $this->createProvider(
            $repository,
            [
                17 => [
                    'plot_timerange' => '30',
                ],
            ],
            2000000
        );

        $data = $provider->getData($account, $installation);

        $this->assertSame(30, $data['configuration']['plotTimerange']);
        $this->assertSame(20, $data['configuration']['plotPoints']);
    }

    public function testUsesLegacyDefaultValuesWhenNoBodyValueEntryExists(): void
    {
        $account = $this->createAccount(7);
        $installation = $this->createInstallation($account, 17);

        $repository = $this->createStub(UserRepository::class);
        $repository->method('getLatestEntryFor')->willReturn(null);
        $repository->method('findWeightHistoryFor')->willReturn([]);
        $repository->method('findBodyCompositionHistoryFor')->willReturn([]);

        $data = $this->createProvider($repository, [])->getData($account, $installation);

        $this->assertSame([
            'weight' => 0.0,
            'pulseRest' => 0,
            'pulseMax' => 0,
            'fat' => 0.0,
            'water' => 0.0,
            'muscles' => 0.0,
        ], $data['latest']);
        $this->assertSame([
            'desiredWeight' => 0,
            'plotPoints' => 20,
            'plotTimerange' => 0,
        ], $data['configuration']);
    }

    public function testRejectsInstallationOwnedByAnotherAccount(): void
    {
        $account = $this->createAccount(7);
        $otherAccount = $this->createAccount(8);
        $installation = $this->createInstallation($otherAccount, 17);

        $repository = $this->createMock(UserRepository::class);
        $repository->expects($this->never())->method('getLatestEntryFor');

        $provider = $this->createProvider($repository, []);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The Sportler panel installation is not available for this account.');

        $provider->getData($account, $installation);
    }

    public function testRejectsInactiveInstallation(): void
    {
        $account = $this->createAccount(7);
        $installation = $this->createInstallation($account, 17, PluginInstallation::STATE_INACTIVE);

        $repository = $this->createMock(UserRepository::class);
        $repository->expects($this->never())->method('getLatestEntryFor');

        $provider = $this->createProvider($repository, []);

        $this->expectException(InvalidArgumentException::class);

        $provider->getData($account, $installation);
    }

    public function testRejectsInstallationWithAnotherStableKey(): void
    {
        $account = $this->createAccount(7);
        $installation = $this->createInstallation($account, 17, PluginInstallation::STATE_ACTIVE, 'AnotherPanel');

        $repository = $this->createMock(UserRepository::class);
        $repository->expects($this->never())->method('getLatestEntryFor');

        $provider = $this->createProvider($repository, []);

        $this->expectException(InvalidArgumentException::class);

        $provider->getData($account, $installation);
    }

    public function testRejectsInstallationOfAnotherPluginType(): void
    {
        $account = $this->createAccount(7);
        $installation = $this->createInstallation(
            $account,
            17,
            PluginInstallation::STATE_ACTIVE,
            'RunalyzePluginPanel_Sportler',
            PluginInstallation::TYPE_STAT
        );

        $repository = $this->createMock(UserRepository::class);
        $repository->expects($this->never())->method('getLatestEntryFor');

        $provider = $this->createProvider($repository, []);

        $this->expectException(InvalidArgumentException::class);

        $provider->getData($account, $installation);
    }

    public function testExposesConfigurationDefaultsForInactiveInstallation(): void
    {
        $account = $this->createAccount(7);
        $installation = $this->createInstallation($account, 17, PluginInstallation::STATE_INACTIVE);

        $data = $this->createProvider($this->createStub(UserRepository::class), [])
            ->getConfigurationData($account, $installation);

        $this->assertSame([
            'desiredWeight' => 0,
            'plotPoints' => 20,
            'plotTimerange' => 0,
        ], $data['configuration']);
        $this->assertSame(PluginInstallation::STATE_INACTIVE, $data['active']);
    }

    public function testConfigurationReadRejectsInstallationOwnedByAnotherAccount(): void
    {
        $storage = $this->createMock(PluginConfigurationStorageInterface::class);
        $storage->expects($this->never())->method('loadForPlugins');

        $this->expectException(InvalidArgumentException::class);

        $this->providerWithStorage($storage)->getConfigurationData(
            $this->createAccount(7),
            $this->createInstallation($this->createAccount(8), 17)
        );
    }

    public function testSavesValidatedNumericConfigurationValues(): void
    {
        $account = $this->createAccount(7);
        $installation = $this->createInstallation($account, 17);

        $storage = $this->createMock(PluginConfigurationStorageInterface::class);
        $storage->expects($this->once())->method('loadForPlugins')->with([17])->willReturn([
            17 => [
                'wunschgewicht' => '0',
                'plot_points' => '20',
            ],
        ]);
        $storage->expects($this->exactly(2))
            ->method('update')
            ->willReturnCallback(static function (int $pluginId, string $key, string $value): void {
                self::assertSame(17, $pluginId);
                self::assertContains([$key, $value], [
                    ['wunschgewicht', '75'],
                    ['plot_points', '12'],
                ]);
            });
        $storage->expects($this->once())->method('insert')->with(17, 'plot_timerange', '30');

        $provider = $this->providerWithStorage($storage);
        $provider->updateConfiguration($account, $installation, [
            'wunschgewicht' => '75',
            'plot_points' => '12',
            'plot_timerange' => '30',
        ]);
    }

    public function testIgnoresInvalidConfigurationValues(): void
    {
        $account = $this->createAccount(7);
        $installation = $this->createInstallation($account, 17);

        $storage = $this->createMock(PluginConfigurationStorageInterface::class);
        $storage->expects($this->once())->method('loadForPlugins')->willReturn([]);
        $storage->expects($this->never())->method('insert');
        $storage->expects($this->never())->method('update');

        $this->providerWithStorage($storage)->updateConfiguration($account, $installation, [
            'wunschgewicht' => '-1',
            'plot_points' => '0',
            'plot_timerange' => 'unknown',
        ]);
    }

    public function testRejectsCrossAccountConfigurationWrites(): void
    {
        $storage = $this->createMock(PluginConfigurationStorageInterface::class);
        $storage->expects($this->never())->method('loadForPlugins');
        $storage->expects($this->never())->method('insert');
        $storage->expects($this->never())->method('update');

        $this->expectException(InvalidArgumentException::class);

        $this->providerWithStorage($storage)->updateConfiguration(
            $this->createAccount(7),
            $this->createInstallation($this->createAccount(8), 17),
            [
                'plot_points' => '30',
            ]
        );
    }

    public function testPresenterConvertsWeightAndPreservesMissingMeasurementsAndTarget(): void
    {
        $account = $this->createAccount(7);
        $installation = $this->createInstallation($account, 17);
        $repository = $this->createStub(UserRepository::class);
        $repository->method('getLatestEntryFor')->willReturn(null);
        $repository->method('findWeightHistoryFor')->willReturn([[
            'time' => 100,
            'weight' => 70.0,
            'pulseRest' => 0,
        ]]);
        $repository->method('findBodyCompositionHistoryFor')->willReturn([[
            'time' => 100,
            'fat' => null,
            'water' => 0.0,
            'muscles' => null,
        ]]);
        $configuration = $this->createStub(ConfigurationManager::class);
        $configuration->method('getList')->willReturn(new RunalyzeConfigurationList(new FakeTranslator(), [
            'general.WEIGHT_UNIT' => WeightUnit::POUNDS,
        ]));
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('@2000000'));
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('getLocale')->willReturn('de_DE');
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => match ($id) {
            'Weight' => 'Gewicht',
            'Resting HR' => 'Ruhepuls',
            default => $id,
        });
        $presenter = new SportlerPanelPresenter($this->createProvider($repository, [
            17 => [
                'wunschgewicht' => '150',
            ],
        ]), $configuration, $clock, $translator);

        $data = $presenter->present($account, $installation);
        $this->assertNull($data['composition_chart']);
        $specification = json_decode($data['weight_chart']['specification'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('lbs', $specification['yAxes'][0]['formatter']['unit']);
        $this->assertSame('Gewicht', $specification['series'][0]['name']);
        $this->assertSame('Ruhepuls', $specification['series'][1]['name']);
        $this->assertSame('day-month', $specification['xAxis']['formatter']['kind']);
        $this->assertSame('de-DE', $specification['xAxis']['formatter']['locale']);
        $this->assertSame(86400000, $specification['xAxis']['minInterval']);
        $this->assertArrayNotHasKey('alignTicks', $specification['yAxes'][1]);
        $this->assertArrayNotHasKey('min', $specification['yAxes'][1]);
        $this->assertFalse($specification['yAxes'][1]['show']);
        $this->assertSame(150, $specification['yAxes'][0]['min']);
        $this->assertSame(156, $specification['yAxes'][0]['max']);
        $this->assertSame(150, $specification['series'][0]['target']);
        $this->assertCount(1, $specification['series'][0]['data']);
        $this->assertEqualsWithDelta(154.32354, $specification['series'][0]['data'][0][1], 0.00001);
        $this->assertSame([[100000, null]], $specification['series'][1]['data']);
        $this->assertSame(2000000000, $specification['xAxis']['max']);
    }

    public function testPresenterKeepsConstantRestingHeartRateAtMeasurementScale(): void
    {
        $account = $this->createAccount(7);
        $installation = $this->createInstallation($account, 17);
        $repository = $this->createStub(UserRepository::class);
        $repository->method('getLatestEntryFor')->willReturn(null);
        $repository->method('findWeightHistoryFor')->willReturn([
            [
                'time' => 200,
                'weight' => 71.5,
                'pulseRest' => 68,
            ],
            [
                'time' => 100,
                'weight' => 70.0,
                'pulseRest' => 68,
            ],
        ]);
        $repository->method('findBodyCompositionHistoryFor')->willReturn([]);
        $configuration = $this->createStub(ConfigurationManager::class);
        $configuration->method('getList')->willReturn(new RunalyzeConfigurationList(new FakeTranslator(), [
            'general.WEIGHT_UNIT' => WeightUnit::KG,
        ]));
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('@10000000'));
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('getLocale')->willReturn('en');
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => $id);
        $presenter = new SportlerPanelPresenter($this->createProvider($repository, []), $configuration, $clock, $translator);

        $data = $presenter->present($account, $installation);
        $specification = json_decode($data['weight_chart']['specification'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('month-year', $specification['xAxis']['formatter']['kind']);
        $this->assertSame(2678400000, $specification['xAxis']['minInterval']);
        $this->assertArrayNotHasKey('min', $specification['yAxes'][0]);
        $this->assertArrayNotHasKey('max', $specification['yAxes'][0]);
        $this->assertSame(67, $specification['yAxes'][1]['min']);
        $this->assertSame(69, $specification['yAxes'][1]['max']);
        $this->assertTrue($specification['yAxes'][1]['show']);
        $this->assertSame([[100000, 68], [200000, 68]], $specification['series'][1]['data']);
    }

    private function providerWithStorage(PluginConfigurationStorageInterface $storage): SportlerPanelDataProvider
    {
        return new SportlerPanelDataProvider(
            $this->createStub(UserRepository::class),
            $storage,
            $this->createStub(ClockInterface::class)
        );
    }

    /**
     * @param array<int, array<string, string>> $configuration
     */
    private function createProvider(
        UserRepository $repository,
        array $configuration,
        int $timestamp = 2000000
    ): SportlerPanelDataProvider {
        $configurationStorage = $this->createStub(PluginConfigurationStorageInterface::class);
        $configurationStorage->method('loadForPlugins')->willReturn($configuration);

        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('@' . $timestamp));

        return new SportlerPanelDataProvider($repository, $configurationStorage, $clock);
    }

    private function createAccount(int $id): Account
    {
        $account = new Account(1_700_000_000);
        new ReflectionProperty(Account::class, 'id')->setValue($account, $id);

        return $account;
    }

    private function createInstallation(
        Account $account,
        int $id,
        int $active = PluginInstallation::STATE_ACTIVE,
        string $key = 'RunalyzePluginPanel_Sportler',
        string $type = PluginInstallation::TYPE_PANEL
    ): PluginInstallation {
        $installation = new PluginInstallation()
            ->setAccount($account)
            ->setKey($key)
            ->setType($type)
            ->setActive($active);
        new ReflectionProperty(PluginInstallation::class, 'id')->setValue($installation, $id);

        return $installation;
    }

    public function testTooLongPlotTimeRangeIsLimited(): void
    {
        $account = $this->createAccount(7);
        $installation = $this->createInstallation($account, 17);
        $provider = $this->createProvider($this->createStub(UserRepository::class), [
            17 => [
                'plot_timerange' => '9223372036854775807',
            ],
        ]);

        $this->assertSame(36500, $provider->getData($account, $installation)['configuration']['plotTimerange']);
    }
}
