<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManager;
use Doctrine\Persistence\ObjectManager;
use GuzzleHttp\Client;
use Runalyze\Bundle\CoreBundle\ArgumentResolver\AccountValueResolver;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\ClimbFinder;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\ClimbScoreCalculator;
use Runalyze\Bundle\CoreBundle\Component\Account\Registration;
use Runalyze\Bundle\CoreBundle\Component\Activity\SharedAthleteRequest;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TerrainChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackChartData;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchFormOptions;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\FinderFactory;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\FinderFactoryInterface;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\Availability;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\FileHandler;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\GenerateJsonData;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\GeneratePoster;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\PosterGenerationStateResolver;
use Runalyze\Bundle\CoreBundle\EntityListener\ActivityListener;
use Runalyze\Bundle\CoreBundle\EntityListener\EquipmentUpdateSubscriber;
use Runalyze\Bundle\CoreBundle\EntityListener\RaceResultListener;
use Runalyze\Bundle\CoreBundle\EntityListener\RouteListener;
use Runalyze\Bundle\CoreBundle\EntityListener\UserListener;
use Runalyze\Bundle\CoreBundle\EventListener\AccountLastActionListener;
use Runalyze\Bundle\CoreBundle\EventListener\ConsoleExceptionListener;
use Runalyze\Bundle\CoreBundle\EventListener\LocaleListener;
use Runalyze\Bundle\CoreBundle\EventListener\MaintenanceListener;
use Runalyze\Bundle\CoreBundle\EventListener\RecalculationTasksPerformerListener;
use Runalyze\Bundle\CoreBundle\EventListener\TablePrefixSubscriber;
use Runalyze\Bundle\CoreBundle\EventListener\UserLocaleListener;
use Runalyze\Bundle\CoreBundle\EventListener\UserTimezoneListener;
use Runalyze\Bundle\CoreBundle\EventListener\WorkerReadinessListener;
use Runalyze\Bundle\CoreBundle\Form\ActivityType;
use Runalyze\Bundle\CoreBundle\Form\BodyValuesType;
use Runalyze\Bundle\CoreBundle\Form\EquipmentCategoryType;
use Runalyze\Bundle\CoreBundle\Form\EquipmentType;
use Runalyze\Bundle\CoreBundle\Form\MultiImporterType;
use Runalyze\Bundle\CoreBundle\Form\RaceResultType;
use Runalyze\Bundle\CoreBundle\Form\Settings\AccountType;
use Runalyze\Bundle\CoreBundle\Form\Settings\SportType;
use Runalyze\Bundle\CoreBundle\Form\Settings\SportTypeType;
use Runalyze\Bundle\CoreBundle\Form\Tools\Anova\AnovaType;
use Runalyze\Bundle\CoreBundle\Form\Tools\PosterType;
use Runalyze\Bundle\CoreBundle\Form\Tools\TrendAnalysis\TrendAnalysisType;
use Runalyze\Bundle\CoreBundle\Form\Type\ActivityEquipmentType;
use Runalyze\Bundle\CoreBundle\Form\Type\ActivityLapIntensityChoiceType;
use Runalyze\Bundle\CoreBundle\Form\Type\ActivityTypeChoiceType;
use Runalyze\Bundle\CoreBundle\Form\Type\DistanceType;
use Runalyze\Bundle\CoreBundle\Form\Type\ElevationType;
use Runalyze\Bundle\CoreBundle\Form\Type\EnergyKcalType;
use Runalyze\Bundle\CoreBundle\Form\Type\EnergyType;
use Runalyze\Bundle\CoreBundle\Form\Type\HrZoneBoundType;
use Runalyze\Bundle\CoreBundle\Form\Type\PowerType;
use Runalyze\Bundle\CoreBundle\Form\Type\RpeType;
use Runalyze\Bundle\CoreBundle\Form\Type\SportChoiceType;
use Runalyze\Bundle\CoreBundle\Form\Type\TemperatureType;
use Runalyze\Bundle\CoreBundle\Form\Type\WeatherConditionType;
use Runalyze\Bundle\CoreBundle\Form\Type\WeightType;
use Runalyze\Bundle\CoreBundle\Form\Type\WindSpeedType;
use Runalyze\Bundle\CoreBundle\MessageHandler\BackupGenerationMessageHandler;
use Runalyze\Bundle\CoreBundle\MessageHandler\PosterGenerationMessageHandler;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelRegistry;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsFilterFactory;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsRegistry;
use Runalyze\Bundle\CoreBundle\Repository\WeathercacheRepository;
use Runalyze\Bundle\CoreBundle\Services\AccountChecker;
use Runalyze\Bundle\CoreBundle\Services\AccountMailer;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityContextFactory;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityShareMenu;
use Runalyze\Bundle\CoreBundle\Services\Activity\AgeGradeLookup;
use Runalyze\Bundle\CoreBundle\Services\Activity\DataSeriesRemover;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Bundle\CoreBundle\Services\AjaxLoginResponseFactory;
use Runalyze\Bundle\CoreBundle\Services\AutomaticReloadFlagSetter;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationUpdater;
use Runalyze\Bundle\CoreBundle\Services\Dashboard\DashboardStatisticsProvider;
use Runalyze\Bundle\CoreBundle\Services\DisposableDomainProvider;
use Runalyze\Bundle\CoreBundle\Services\DoctrinePluginConfigurationStorage;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityCache;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityContextAdapterFactory;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityDataContainerFilter;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityDataContainerToActivityContextConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\ElevationCorrection;
use Runalyze\Bundle\CoreBundle\Services\Import\FileImporter;
use Runalyze\Bundle\CoreBundle\Services\Import\GeoTiffReader;
use Runalyze\Bundle\CoreBundle\Services\Import\TimezoneLookup;
use Runalyze\Bundle\CoreBundle\Services\Import\WeatherForecast;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use Runalyze\Bundle\CoreBundle\Services\LegacyContentResponseFactory;
use Runalyze\Bundle\CoreBundle\Services\LegacyPluginOutputRenderer;
use Runalyze\Bundle\CoreBundle\Services\PluginConfigurationStorageInterface;
use Runalyze\Bundle\CoreBundle\Services\PluginDiscovery;
use Runalyze\Bundle\CoreBundle\Services\PluginInstallationManager;
use Runalyze\Bundle\CoreBundle\Services\PluginSettingsProvider;
use Runalyze\Bundle\CoreBundle\Services\PrivacyGuard;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\RecalculationManager;
use Runalyze\Bundle\CoreBundle\Services\Selection\SportSelectionFactory;
use Runalyze\Bundle\CoreBundle\Services\SessionRequestProcessor;
use Runalyze\Bundle\CoreBundle\Services\Sha256SaltedEncoder;
use Runalyze\Bundle\CoreBundle\Services\SharedAthleteStatisticsProvider;
use Runalyze\Bundle\CoreBundle\Services\SumPlotFactory;
use Runalyze\Bundle\CoreBundle\Services\SupportedLocales;
use Runalyze\Bundle\CoreBundle\Services\UnitSystemFactory;
use Runalyze\Bundle\CoreBundle\Services\UnsubscribeHashGenerator;
use Runalyze\Bundle\CoreBundle\Services\UserLocaleSynchronizer;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\ORM\LoadAccountData;
use Runalyze\Metrics\Distance\Unit\AbstractDistanceUnit;
use Runalyze\Metrics\Energy\Unit\AbstractEnergyUnit;
use Runalyze\Metrics\Temperature\Unit\AbstractTemperatureUnit;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceInDecimalFormatUnit;
use Runalyze\Metrics\Weight\Unit\AbstractWeightUnit;
use Runalyze\Parser\Activity\Converter\FitConverter;
use Runalyze\Parser\Activity\Converter\TtbinConverter;
use Runalyze\Service\ElevationCorrection\Strategy\Geonames;
use Runalyze\Service\ElevationCorrection\Strategy\GeoTiff;
use Runalyze\Service\ElevationCorrection\Strategy\GoogleMaps;
use Runalyze\Service\RouteNameEvaluation\RouteNameEvalFactory;
use Runalyze\Service\RouteNameEvaluation\RouteNameEvalOsm;
use Runalyze\Service\WeatherForecast\DatabaseCacheInterface;
use Runalyze\Service\WeatherForecast\Strategy\DarkSky;
use Runalyze\Service\WeatherForecast\Strategy\DatabaseCache;
use Runalyze\Service\WeatherForecast\Strategy\MeteostatNet;
use Runalyze\Service\WeatherForecast\Strategy\OpenWeatherMap;
use Runalyze\Sports\ClimbQuantification\FietsIndex;
use Runalyze\Translation\LegacyTranslationScope;
use Runalyze\View\Activity\Feed;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $containerConfigurator): void {
    $localesFile = __DIR__ . '/locales.php';
    $locales = file_exists($localesFile) ? require $localesFile : [];

    $parameters = $containerConfigurator->parameters();

    $parameters->set('locales', $locales);

    $parameters->set('RUNALYZE_VERSION', '%env(string:RUNALYZE_VERSION)%');

    $parameters->set('RUNALYZE_DATE', '%env(string:RUNALYZE_DATE)%');

    $parameters->set('locale', '%env(string:LOCALE)%');

    $parameters->set('app.locale', '%env(string:LOCALE)%');

    $parameters->set('app.secret', '%env(string:APP_SECRET)%');

    $parameters->set('app.update_disabled', '%env(string:UPDATE_DISABLED)%');

    $parameters->set('app.user_can_register', '%env(bool:USER_CAN_REGISTER)%');

    $parameters->set('app.user_disable_account_activation', '%env(bool:USER_DISABLE_ACCOUNT_ACTIVATION)%');

    $parameters->set('app.maintenance', '%env(bool:MAINTENANCE)%');

    $parameters->set('app.backup_storage_period', '%env(int:BACKUP_STORAGE_PERIOD)%');

    $parameters->set('app.poster_storage_period', '%env(int:POSTER_STORAGE_PERIOD)%');

    $parameters->set('app.feedback_mail', '%env(string:FEEDBACK_MAIL)%');

    $parameters->set('app.database_host', '%env(string:DATABASE_HOST)%');

    $parameters->set('app.database_prefix', '%env(string:DATABASE_PREFIX)%');

    $parameters->set('app.database_port', '%env(int:DATABASE_PORT)%');

    $parameters->set('app.database_name', '%env(string:DATABASE_NAME)%');

    $parameters->set('app.database_user', '%env(string:DATABASE_USER)%');

    $parameters->set('app.database_password', '%env(string:DATABASE_PASSWORD)%');

    $parameters->set('app.mail_sender', '%env(MAIL_SENDER)%');

    $parameters->set('app.mail_name', '%env(MAIL_NAME)%');

    $parameters->set('app.mail_localdomain', '%env(MAIL_LOCALDOMAIN)%');

    $parameters->set('app.weather_max_age_for_current_conditions', '%env(int:WEATHER_MAX_AGE_FOR_CURRENT_CONDITIONS)%');

    $parameters->set('app.weather_proxy', '%env(string:WEATHER_PROXY)%');

    $parameters->set('app.openweathermap_api_key', '%env(string:OPENWEATHERMAP_API_KEY)%');

    $parameters->set('app.meteostatnet_api_key', '%env(string:METEOSTAT_API_KEY)%');

    $parameters->set('app.darksky_api_key', '%env(string:DARKSKY_API_KEY)%');

    $parameters->set('app.nokia_here_appid', '%env(string:NOKIA_HERE_APPID)%');

    $parameters->set('app.nokia_here_token', '%env(string:NOKIA_HERE_TOKEN)%');

    $parameters->set('app.thunderforest_api_key', '%env(string:THUNDERFOREST_API_KEY)%');

    $parameters->set('app.mapbox_api_key', '%env(string:MAPBOX_API_KEY)%');

    $parameters->set('app.geonames_username', '%env(string:GEONAMES_USERNAME)%');

    $parameters->set('app.osm_overpass_url', '%env(string:OSM_OVERPASS_URL)%');

    $parameters->set('app.osm_overpass_proxy', '%env(string:OSM_OVERPASS_PROXY)%');

    $parameters->set('app.perl_path', '%env(string:PERL_PATH)%');

    $parameters->set('app.python3_path', '%env(string:PYTHON3_PATH)%');

    $parameters->set('app.rsvg_path', '%env(string:RSVG_PATH)%');

    $parameters->set('app.inkscape_path', '%env(string:INKSCAPE_PATH)%');

    $parameters->set('app.ttbin_path', '%env(string:TTBIN_PATH)%');

    $parameters->set('app.sqlite_mod_spatialite', '%env(string:SQLITE_MOD_SPATIALITE)%');

    $parameters->set('app.data_directory', '%kernel.project_dir%/data');

    $parameters->set('redis.default.dsn', '%env(string:REDIS_URL)%');

    $services = $containerConfigurator->services();

    $services->defaults()
        ->autowire(true)
        ->autoconfigure(true);

    $services->set(DoctrinePluginConfigurationStorage::class);

    $services->set(LegacyContentResponseFactory::class);
    $services->set(AjaxLoginResponseFactory::class);

    $services->set(LegacyPluginOutputRenderer::class);

    $services->set(PluginDiscovery::class);

    $services->set(PluginInstallationManager::class);

    $services->set(PluginSettingsProvider::class);

    $services->set(PanelRegistry::class);

    $services->set(StatisticsFilterFactory::class);

    $services->set(StatisticsRegistry::class);

    $services->load('Runalyze\\Plugins\\', __DIR__ . '/../plugins/{Panels,Statistics}/*/Controller/**/*.php');

    $containerConfigurator->import(__DIR__ . '/../plugins/{Panels,Statistics}/*/config/services.php');

    $services->set(DashboardStatisticsProvider::class);

    $services->set(SharedAthleteStatisticsProvider::class);

    $services->set(SumPlotFactory::class);

    $services->alias(PluginConfigurationStorageInterface::class, DoctrinePluginConfigurationStorage::class);

    $services->load('Runalyze\Bundle\CoreBundle\Controller\\', __DIR__ . '/../src/CoreBundle/Controller');

    $services->load('Runalyze\Bundle\GlossaryBundle\Controller\\', __DIR__ . '/../vendor/runalyze/glossary/Controller');

    $services->load('Runalyze\Bundle\CoreBundle\Command\\', __DIR__ . '/../src/CoreBundle/Command');

    $services->load('Runalyze\Bundle\CoreBundle\Repository\\', __DIR__ . '/../src/CoreBundle/Repository')
        ->exclude(__DIR__ . '/../src/CoreBundle/Repository/{DatasetRepository.php,HrvRepository.php,PluginConfRepository.php,PluginRepository.php,RouteRepository.php,SwimdataRepository.php,TrackdataRepository.php}');

    $services->set(FinderFactory::class);

    $services->alias(FinderFactoryInterface::class, FinderFactory::class);

    $services->load('Runalyze\Migrations\\', __DIR__ . '/../migrations/*')
        ->bind('$DatabasePrefix', '%app.database_prefix%');

    $services->set(ClimbFinder::class);
    $services->set(ClimbScoreCalculator::class);
    $services->set(FietsIndex::class);

    $services->alias(EntityManager::class, 'doctrine.orm.default_entity_manager');
    $services->alias(ObjectManager::class, 'doctrine.orm.default_entity_manager');

    $services->set(AccountValueResolver::class);

    $services->set(AccountLastActionListener::class);

    $services->set(ConsoleExceptionListener::class);

    $services->set(LocaleListener::class);

    $services->set(MaintenanceListener::class);

    $services->set(RecalculationTasksPerformerListener::class);

    $services->set(UserLocaleListener::class);

    $services->set(UserLocaleSynchronizer::class);

    $services->set(SupportedLocales::class)
        ->arg('$locales', '%locales%');

    $services->set(UserTimezoneListener::class);

    $services->set(Sha256SaltedEncoder::class);

    $services->set(UnsubscribeHashGenerator::class)
        ->arg('$appSecret', '%app.secret%');

    $services->set(TablePrefixSubscriber::class)
        ->arg('$prefix', '%app.database_prefix%');

    $services->set(AccountChecker::class);

    $services->set(AccountMailer::class);

    $services->set(Registration::class);

    $services->set(TrackChartData::class);

    $services->set(TerrainChartFactory::class);

    $services->set(SearchFormOptions::class);

    $services->set(LegacyCache::class)
        ->arg('$path', '%app.data_directory%');

    if (in_array($containerConfigurator->env(), ['dev', 'test', 'test_empty'], true)) {
        $services->set(LoadAccountData::class);
    }

    $services->set(ActivityListener::class);

    $services->set(RaceResultListener::class);

    $services->set(RouteListener::class);

    $services->set(UserListener::class);

    $services->set(EquipmentUpdateSubscriber::class)
        ->tag('doctrine.event_listener', [
            'event' => 'onFlush',
            'connection' => 'default',
            'lazy' => true,
        ]);

    $services->set(ActivityType::class);

    $services->set(BodyValuesType::class);

    $services->set(EquipmentCategoryType::class);

    $services->set(EquipmentType::class);

    $services->set(MultiImporterType::class);

    $services->set(RaceResultType::class);

    $services->set(AccountType::class);

    $services->set(SportType::class);

    $services->set(SportTypeType::class);

    $services->set(AnovaType::class);

    $services->set(PosterType::class);

    $services->set(TrendAnalysisType::class);

    $services->set(ActivityEquipmentType::class);

    $services->set(ActivityLapIntensityChoiceType::class);

    $services->set(ActivityTypeChoiceType::class);

    $services->set(DistanceType::class);

    $services->set(ElevationType::class);

    $services->set(EnergyKcalType::class);

    $services->set(EnergyType::class);

    $services->set(HrZoneBoundType::class);

    $services->set(PowerType::class);

    $services->set(RpeType::class);

    $services->set(SportChoiceType::class);

    $services->set(TemperatureType::class);

    $services->set(WeatherConditionType::class);

    $services->set(WeightType::class);

    $services->set(WindSpeedType::class);

    $services->set(AutomaticReloadFlagSetter::class);

    $services->set(PrivacyGuard::class);

    $services->set(ActivityContextFactory::class);

    $services->set(ActivityShareMenu::class);

    $services->set(AgeGradeLookup::class);

    $services->set(DataSeriesRemover::class);

    $services->set(SharedActivityUrlGenerator::class);
    $services->set(SharedAthleteRequest::class);

    $services->set(LegacyTranslationScope::class);

    $services->set(ConfigurationManager::class);

    $services->set(ConfigurationUpdater::class)
        ->lazy(true);

    $services->set(RecalculationManager::class)
        ->lazy(true);

    $services->set(SportSelectionFactory::class);

    $services->set(UnitSystemFactory::class);

    $services->set('app.unit_system.distance', AbstractDistanceUnit::class)
        ->factory([
            service(UnitSystemFactory::class),
            'getDistanceUnit',
        ]);

    $services->set('app.unit_system.elevation', AbstractDistanceUnit::class)
        ->factory([
            service(UnitSystemFactory::class),
            'getElevationUnit',
        ]);

    $services->alias(AbstractDistanceUnit::class . ' $distanceUnit', 'app.unit_system.distance');

    $services->alias(AbstractDistanceUnit::class . ' $elevationUnit', 'app.unit_system.elevation');

    $services->set('app.unit_system.energy', AbstractEnergyUnit::class)
        ->factory([
            service(UnitSystemFactory::class),
            'getEnergyUnit',
        ]);

    $services->alias(AbstractEnergyUnit::class . ' $energyUnit', 'app.unit_system.energy');

    $services->set('app.unit_system.temperature', AbstractTemperatureUnit::class)
        ->factory([
            service(UnitSystemFactory::class),
            'getTemperatureUnit',
        ]);

    $services->alias(AbstractTemperatureUnit::class . ' $temperatureUnit', 'app.unit_system.temperature');

    $services->set('app.unit_system.wind_speed', AbstractPaceInDecimalFormatUnit::class)
        ->factory([
            service(UnitSystemFactory::class),
            'getWindSpeedUnit',
        ]);

    $services->alias(AbstractPaceInDecimalFormatUnit::class . ' $velocityUnit', 'app.unit_system.wind_speed');

    $services->set('app.unit_system.weight', AbstractWeightUnit::class)
        ->factory([
            service(UnitSystemFactory::class),
            'getWeightUnit',
        ]);

    $services->alias(AbstractWeightUnit::class . ' $weightUnit', 'app.unit_system.weight');

    $containerConfigurator->extension('twig', [
        'globals' => [
            'locales' => '%locales%',
        ],
    ]);

    $services->load('Runalyze\Bundle\CoreBundle\Twig\\', __DIR__ . '/../src/CoreBundle/Twig/*Extension.php')
        ->tag('twig.attribute_extension');

    $services->set(GenerateJsonData::class)
        ->arg('$projectDir', '%kernel.project_dir%');

    $services->set(GeneratePoster::class)
        ->arg('$projectDir', '%kernel.project_dir%')
        ->arg('$Python3Path', '%app.python3_path%');

    $services->set(Availability::class)
        ->arg('$RsvgPath', '%app.rsvg_path%')
        ->arg('$InkscapePath', '%app.inkscape_path%')
        ->arg('$Python3Path', '%app.python3_path%');

    $services->set(FileHandler::class)
        ->arg('$DataDir', '%app.data_directory%');

    if ($containerConfigurator->env() === 'prod') {
        $services->set(WorkerReadinessListener::class);
    }

    $services->set(BackupGenerationMessageHandler::class)
        ->arg('$dataDirectory', '%app.data_directory%')
        ->arg('$databasePrefix', '%app.database_prefix%')
        ->arg('$runalyzeVersion', '%RUNALYZE_VERSION%');

    $services->set(PosterGenerationStateResolver::class);

    $services->set(PosterGenerationMessageHandler::class)
        ->arg('$dataDirectory', '%app.data_directory%')
        ->arg('$rsvgPath', '%app.rsvg_path%');

    $services->set(Feed::class);

    $services->set(Client::class);

    $services->set(FitConverter::class)
        ->arg('$PathToPerl', '%app.perl_path%')
        ->arg('$PathToFitPerlScript', '%kernel.project_dir%/call/perl/fittorunalyze.pl');

    $services->set(TtbinConverter::class)
        ->arg('$PathToConverter', '%kernel.project_dir%/%app.ttbin_path%');

    $services->set(ActivityContextAdapterFactory::class);

    $services->set(ActivityDataContainerToActivityContextConverter::class);

    $services->set(WeatherForecast::class);

    $services->set(FileImporter::class)
        ->arg('$DirectoryForFailedImports', '%app.data_directory%/import/activity/failed');

    $services->set(ActivityDataContainerFilter::class);

    $services->set(ActivityCache::class);

    $services->set(DarkSky::class)
        ->arg('$ApiKey', '%app.darksky_api_key%');

    $services->set(OpenWeatherMap::class)
        ->arg('$ApiKey', '%app.openweathermap_api_key%')
        ->arg('$Proxy', '%app.weather_proxy%')
        ->arg('$maxAgeInSeconds', '%app.weather_max_age_for_current_conditions%');

    $services->set(MeteostatNet::class)
        ->arg('$ApiKey', '%app.meteostatnet_api_key%')
        ->arg('$Proxy', '%app.weather_proxy%');

    $services->alias(DatabaseCacheInterface::class, WeathercacheRepository::class);

    $services->set(DatabaseCache::class);

    $services->set(GeoTiffReader::class)
        ->arg('$directory', '%app.data_directory%/srtm');

    $services->set(GeoTiff::class)
        ->arg('$Reader', service(GeoTiffReader::class));

    $services->set(Geonames::class)
        ->arg('$GeonamesUsername', '%app.geonames_username%');

    $services->set(GoogleMaps::class);

    $services->set(ElevationCorrection::class);

    $services->set(RouteNameEvalFactory::class);

    $services->set(RouteNameEvalOsm::class)
        ->arg('$Url', '%app.osm_overpass_url%')
        ->arg('$Proxy', '%app.osm_overpass_proxy%');

    $services->set(TimezoneLookup::class)
        ->arg('$PathToTimeZoneDatabase', '%app.data_directory%/timezone.sqlite')
        ->arg('$SpatialiteExtensionName', '%app.sqlite_mod_spatialite%')
        ->arg('$SilentExceptions', true);

    $services->set(SessionRequestProcessor::class);

    $services->set(DisposableDomainProvider::class)
        ->arg('$projectDir', '%kernel.project_dir%');

    $services->load('Runalyze\\Bundle\\CoreBundle\\Validator\\Constraints\\', __DIR__ . '/../src/CoreBundle/Validator/Constraints/*Validator.php');
};
