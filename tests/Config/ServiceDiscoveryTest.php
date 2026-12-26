<?php

declare(strict_types=1);

namespace App\Tests\Config;

use App\EntityListener\ActivityListener;
use App\EntityListener\EquipmentUpdateSubscriber;
use App\EntityListener\RaceResultListener;
use App\EntityListener\RouteListener;
use App\EntityListener\UserListener;
use App\EventListener\AccountLastActionListener;
use App\EventListener\AccountSwitchAuditListener;
use App\EventListener\ConsoleExceptionListener;
use App\EventListener\LocaleListener;
use App\EventListener\MaintenanceListener;
use App\EventListener\RecalculationTasksPerformerListener;
use App\EventListener\SecurityHeadersListener;
use App\EventListener\TablePrefixSubscriber;
use App\EventListener\UserLocaleListener;
use App\EventListener\UserTimezoneListener;
use App\MessageHandler\BackupGenerationMessageHandler;
use App\MessageHandler\GenerationMailHandler;
use App\MessageHandler\PosterGenerationMessageHandler;
use App\Repository\DatasetRepository;
use App\Repository\HrvRepository;
use App\Repository\PluginConfRepository;
use App\Repository\PluginRepository;
use App\Repository\RouteRepository;
use App\Repository\SwimdataRepository;
use App\Repository\TrackdataRepository;
use App\Services\Configuration\ConfigurationManager;
use App\Services\Configuration\ConfigurationUpdater;
use App\Services\Configuration\GeneralSettingsRenderer;
use App\Services\Configuration\GeneralSettingsUpdater;
use App\Services\Configuration\SettingsSubmissionValidator;
use App\Services\ElevationCorrection\Strategy\GeoTiff;
use App\Services\Import\ActivityBulkImporter;
use App\Services\Import\ActivityCache;
use App\Services\Import\ActivityContextAdapterFactory;
use App\Services\Import\ActivityDataContainerFilter;
use App\Services\Import\ActivityDataContainerToActivityContextConverter;
use App\Services\Import\ActivityUploadDirectory;
use App\Services\Import\Converter\FitConverter;
use App\Services\Import\Converter\TtbinConverter;
use App\Services\Import\ElevationCorrection;
use App\Services\Import\FileImporter;
use App\Services\Import\GeoTiffReader;
use App\Services\Import\TimezoneLookup;
use App\Services\Import\WeatherForecast;
use App\Services\Recalculation\RecalculationManager;
use App\Tests\DataFixtures\ORM\LoadAccountData;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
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
        $projectDir = dirname(__DIR__, 2);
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
            SecurityHeadersListener::class,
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
            'App\\EventListener\\',
            'App\\EntityListener\\',
            'App\\MessageHandler\\',
            'App\\Services\\Configuration\\',
            'App\\Services\\Import\\',
            'App\\Services\\Recalculation\\',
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
