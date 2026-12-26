<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Config;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\EntityListener\ActivityListener;
use Runalyze\Bundle\CoreBundle\EntityListener\EquipmentUpdateSubscriber;
use Runalyze\Bundle\CoreBundle\EntityListener\RaceResultListener;
use Runalyze\Bundle\CoreBundle\EntityListener\RouteListener;
use Runalyze\Bundle\CoreBundle\EntityListener\UserListener;
use Runalyze\Bundle\CoreBundle\EventListener\AccountLastActionListener;
use Runalyze\Bundle\CoreBundle\EventListener\AccountSwitchAuditListener;
use Runalyze\Bundle\CoreBundle\EventListener\ConsoleExceptionListener;
use Runalyze\Bundle\CoreBundle\EventListener\FramingProtectionListener;
use Runalyze\Bundle\CoreBundle\EventListener\LocaleListener;
use Runalyze\Bundle\CoreBundle\EventListener\MaintenanceListener;
use Runalyze\Bundle\CoreBundle\EventListener\RecalculationTasksPerformerListener;
use Runalyze\Bundle\CoreBundle\EventListener\TablePrefixSubscriber;
use Runalyze\Bundle\CoreBundle\EventListener\UserLocaleListener;
use Runalyze\Bundle\CoreBundle\EventListener\UserTimezoneListener;
use Runalyze\Bundle\CoreBundle\MessageHandler\BackupGenerationMessageHandler;
use Runalyze\Bundle\CoreBundle\MessageHandler\GenerationMailHandler;
use Runalyze\Bundle\CoreBundle\MessageHandler\PosterGenerationMessageHandler;
use Runalyze\Bundle\CoreBundle\Repository\DatasetRepository;
use Runalyze\Bundle\CoreBundle\Repository\HrvRepository;
use Runalyze\Bundle\CoreBundle\Repository\PluginConfRepository;
use Runalyze\Bundle\CoreBundle\Repository\PluginRepository;
use Runalyze\Bundle\CoreBundle\Repository\RouteRepository;
use Runalyze\Bundle\CoreBundle\Repository\SwimdataRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrackdataRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationUpdater;
use Runalyze\Bundle\CoreBundle\Services\Configuration\GeneralSettingsRenderer;
use Runalyze\Bundle\CoreBundle\Services\Configuration\GeneralSettingsUpdater;
use Runalyze\Bundle\CoreBundle\Services\Configuration\SettingsSubmissionValidator;
use Runalyze\Bundle\CoreBundle\Services\ElevationCorrection\Strategy\GeoTiff;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityBulkImporter;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityCache;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityContextAdapterFactory;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityDataContainerFilter;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityDataContainerToActivityContextConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityUploadDirectory;
use Runalyze\Bundle\CoreBundle\Services\Import\Converter\FitConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\Converter\TtbinConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\ElevationCorrection;
use Runalyze\Bundle\CoreBundle\Services\Import\FileImporter;
use Runalyze\Bundle\CoreBundle\Services\Import\GeoTiffReader;
use Runalyze\Bundle\CoreBundle\Services\Import\TimezoneLookup;
use Runalyze\Bundle\CoreBundle\Services\Import\WeatherForecast;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\RecalculationManager;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\ORM\LoadAccountData;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;

#[Group('default')]
final class ServiceDiscoveryTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function environments(): iterable
    {
        foreach (['prod', 'dev', 'test', 'test_empty'] as $environment) {
            yield $environment => [$environment];
        }
    }

    #[DataProvider('environments')]
    public function testResourceImportsPreserveTheServiceSet(string $environment): void
    {
        $container = new ContainerBuilder();
        $projectDir = dirname(__DIR__, 3);
        $container->setParameter('kernel.project_dir', $projectDir);
        $container->setParameter('kernel.environment', $environment);

        new PhpFileLoader($container, new FileLocator($projectDir . '/config'), $environment)->load('services.php');

        $expected = [
            ActivityListener::class,
            EquipmentUpdateSubscriber::class,
            RaceResultListener::class,
            RouteListener::class,
            UserListener::class,
            AccountLastActionListener::class,
            AccountSwitchAuditListener::class,
            ConsoleExceptionListener::class,
            FramingProtectionListener::class,
            LocaleListener::class,
            MaintenanceListener::class,
            RecalculationTasksPerformerListener::class,
            TablePrefixSubscriber::class,
            UserLocaleListener::class,
            UserTimezoneListener::class,
            BackupGenerationMessageHandler::class,
            GenerationMailHandler::class,
            PosterGenerationMessageHandler::class,
            ConfigurationManager::class,
            ConfigurationUpdater::class,
            GeneralSettingsRenderer::class,
            GeneralSettingsUpdater::class,
            SettingsSubmissionValidator::class,
            ActivityBulkImporter::class,
            ActivityCache::class,
            ActivityContextAdapterFactory::class,
            ActivityDataContainerFilter::class,
            ActivityDataContainerToActivityContextConverter::class,
            ActivityUploadDirectory::class,
            ElevationCorrection::class,
            FileImporter::class,
            FitConverter::class,
            GeoTiffReader::class,
            TimezoneLookup::class,
            TtbinConverter::class,
            WeatherForecast::class,
            RecalculationManager::class,
        ];

        $prefixes = [
            'Runalyze\\Bundle\\CoreBundle\\EventListener\\',
            'Runalyze\\Bundle\\CoreBundle\\EntityListener\\',
            'Runalyze\\Bundle\\CoreBundle\\MessageHandler\\',
            'Runalyze\\Bundle\\CoreBundle\\Services\\Configuration\\',
            'Runalyze\\Bundle\\CoreBundle\\Services\\Import\\',
            'Runalyze\\Bundle\\CoreBundle\\Services\\Recalculation\\',
        ];
        $actual = [];

        foreach ($container->getDefinitions() as $id => $definition) {
            if ($definition->isAbstract() || ! array_any($prefixes, static fn (string $prefix): bool => str_starts_with($id, $prefix))) {
                continue;
            }

            $actual[] = $id;
            $this->assertTrue($definition->isAutowired(), $id);
            $this->assertTrue($definition->isAutoconfigured(), $id);
            $this->assertFalse($definition->isPublic(), $id);
            $this->assertTrue($definition->isShared(), $id);
        }

        $this->assertEqualsCanonicalizing($expected, $actual);
        $this->assertSame($environment !== 'prod', $container->hasDefinition(LoadAccountData::class));

        foreach ([
            DatasetRepository::class,
            HrvRepository::class,
            PluginConfRepository::class,
            PluginRepository::class,
            RouteRepository::class,
            SwimdataRepository::class,
            TrackdataRepository::class,
        ] as $repositoryClass) {
            $repository = $container->getDefinition($repositoryClass);
            $this->assertTrue($repository->isAutowired(), $repositoryClass);
            $this->assertTrue($repository->isAutoconfigured(), $repositoryClass);
            $this->assertFalse($repository->isPublic(), $repositoryClass);
            $this->assertTrue($repository->isShared(), $repositoryClass);
        }

        $this->assertTrue($container->getDefinition(TimezoneLookup::class)->getArgument('$SilentExceptions'));

        $reader = $container->getDefinition(GeoTiff::class)->getArgument('$reader');
        $this->assertInstanceOf(Reference::class, $reader);
        $this->assertSame(GeoTiffReader::class, (string) $reader);
    }
}
