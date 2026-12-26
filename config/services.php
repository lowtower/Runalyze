<?php

declare(strict_types=1);

use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\ClimbFinder;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\ClimbScoreCalculator;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\FietsIndex;
use Runalyze\Bundle\CoreBundle\Component\Account\AccountAccessManager;
use Runalyze\Bundle\CoreBundle\Component\Account\ActivationMailSender;
use Runalyze\Bundle\CoreBundle\Component\Account\FirstAdministrator;
use Runalyze\Bundle\CoreBundle\Component\Account\Registration;
use Runalyze\Bundle\CoreBundle\Component\Activity\ElevationInfoPresenter;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TerrainChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackChartData;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfigurationLoader;
use Runalyze\Bundle\CoreBundle\Component\Search\SearchFormOptions;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryGroup\QueryGroupFactory;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\FinderFactory;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\FinderFactoryInterface;
use Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup\EquipmentStatisticsUpdater;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\Availability;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\FileHandler;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\GenerateJsonData;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\GeneratePoster;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\PosterGenerationStateResolver;
use Runalyze\Bundle\CoreBundle\Component\Unit\DistanceUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\EnergyUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\TemperatureUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\WeightUnit;
use Runalyze\Bundle\CoreBundle\Console\ConsoleCommandRunner;
use Runalyze\Bundle\CoreBundle\Plugin\Panel\PanelRegistry;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsFilterFactory;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsRegistry;
use Runalyze\Bundle\CoreBundle\Security\AdministrationVoter;
use Runalyze\Bundle\CoreBundle\Security\Api\ApiAuthenticator;
use Runalyze\Bundle\CoreBundle\Security\Api\ApiTokenManager;
use Runalyze\Bundle\CoreBundle\Security\ImpersonationVoter;
use Runalyze\Bundle\CoreBundle\Security\TwoFactor\SecretCipher;
use Runalyze\Bundle\CoreBundle\Security\TwoFactor\TotpAuthenticator;
use Runalyze\Bundle\CoreBundle\Security\TwoFactor\TwoFactorEnrolment;
use Runalyze\Bundle\CoreBundle\Security\TwoFactor\TwoFactorFormRenderer;
use Runalyze\Bundle\CoreBundle\Security\TwoFactor\TwoFactorManager;
use Runalyze\Bundle\CoreBundle\Security\TwoFactor\TwoFactorProvider;
use Runalyze\Bundle\CoreBundle\Services\AccountChecker;
use Runalyze\Bundle\CoreBundle\Services\AccountFiles;
use Runalyze\Bundle\CoreBundle\Services\AccountMailer;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityContextFactory;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityFeedRenderer;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityPresentationContextFactory;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityShareMenu;
use Runalyze\Bundle\CoreBundle\Services\Activity\AgeGradeLookup;
use Runalyze\Bundle\CoreBundle\Services\Activity\DataSeriesRemover;
use Runalyze\Bundle\CoreBundle\Services\Activity\HeartRateEnergyModelFactory;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Bundle\CoreBundle\Services\AjaxLoginResponseFactory;
use Runalyze\Bundle\CoreBundle\Services\AutomaticReloadFlagSetter;
use Runalyze\Bundle\CoreBundle\Services\CompiledFilesClearer;
use Runalyze\Bundle\CoreBundle\Services\Dashboard\DashboardStatisticsProvider;
use Runalyze\Bundle\CoreBundle\Services\Dashboard\DataBrowserFactory;
use Runalyze\Bundle\CoreBundle\Services\DisposableDomainProvider;
use Runalyze\Bundle\CoreBundle\Services\DoctrinePluginConfigurationStorage;
use Runalyze\Bundle\CoreBundle\Services\ElevationCorrection\Strategy\Geonames;
use Runalyze\Bundle\CoreBundle\Services\ElevationCorrection\Strategy\GeoTiff;
use Runalyze\Bundle\CoreBundle\Services\FailedJobs\FailedJobManager;
use Runalyze\Bundle\CoreBundle\Services\HeartRateStatisticsUpdater;
use Runalyze\Bundle\CoreBundle\Services\Import\Converter\FitConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\Converter\TtbinConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\GeoTiffReader;
use Runalyze\Bundle\CoreBundle\Services\Import\TimezoneLookup;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use Runalyze\Bundle\CoreBundle\Services\LegacyContentResponseFactory;
use Runalyze\Bundle\CoreBundle\Services\LegacyPluginOutputRenderer;
use Runalyze\Bundle\CoreBundle\Services\OverpassClient;
use Runalyze\Bundle\CoreBundle\Services\PausingHttpClient;
use Runalyze\Bundle\CoreBundle\Services\PluginConfigurationStorageInterface;
use Runalyze\Bundle\CoreBundle\Services\PluginDiscovery;
use Runalyze\Bundle\CoreBundle\Services\PluginInstallationManager;
use Runalyze\Bundle\CoreBundle\Services\PluginSettingsProvider;
use Runalyze\Bundle\CoreBundle\Services\PrivacyGuard;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\RecalculationManager;
use Runalyze\Bundle\CoreBundle\Services\RouteNameEvaluation\RouteNameEval;
use Runalyze\Bundle\CoreBundle\Services\RouteNameEvaluation\RouteNameEvalOsm;
use Runalyze\Bundle\CoreBundle\Services\Selection\SportSelectionFactory;
use Runalyze\Bundle\CoreBundle\Services\SensitiveUrlParameterProcessor;
use Runalyze\Bundle\CoreBundle\Services\SessionRequestProcessor;
use Runalyze\Bundle\CoreBundle\Services\Sha256SaltedEncoder;
use Runalyze\Bundle\CoreBundle\Services\SharedAthleteStatisticsProvider;
use Runalyze\Bundle\CoreBundle\Services\SumPlotFactory;
use Runalyze\Bundle\CoreBundle\Services\SupportedLocales;
use Runalyze\Bundle\CoreBundle\Services\SystemHealthProvider;
use Runalyze\Bundle\CoreBundle\Services\UnitSystemFactory;
use Runalyze\Bundle\CoreBundle\Services\UnsubscribeHashGenerator;
use Runalyze\Bundle\CoreBundle\Services\UserLocaleSynchronizer;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\DatabaseCache;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\MeteostatNet;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\OpenMeteo;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\OpenWeatherMap;
use Runalyze\Bundle\CoreBundle\Services\WritableDirectories;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\ORM\LoadAccountData;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Security\Http\Authenticator\HttpBasicAuthenticator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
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

    $parameters->set('app.open_meteo_enabled', '%env(bool:OPEN_METEO_ENABLED)%');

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
    $parameters->set('app.legacy_cache_directory', '%kernel.project_dir%/var/cache/legacy');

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
    $services->set(DatasetConfigurationLoader::class)
        ->arg('$tablePrefix', '%app.database_prefix%');
    $services->set(DataBrowserFactory::class)
        ->arg('$databasePrefix', '%app.database_prefix%');

    $services->set(SharedAthleteStatisticsProvider::class);

    $services->set(SumPlotFactory::class)
        ->arg('$databasePrefix', '%app.database_prefix%');

    $services->alias(PluginConfigurationStorageInterface::class, DoctrinePluginConfigurationStorage::class);

    $services->load('Runalyze\Bundle\CoreBundle\Controller\\', __DIR__ . '/../src/CoreBundle/Controller');

    $services->load('Runalyze\Bundle\GlossaryBundle\Controller\\', __DIR__ . '/../vendor/runalyze/glossary/Controller');

    $services->load('Runalyze\Bundle\CoreBundle\Command\\', __DIR__ . '/../src/CoreBundle/Command');

    $services->load('Runalyze\Bundle\CoreBundle\Repository\\', __DIR__ . '/../src/CoreBundle/Repository');

    $services->set(FinderFactory::class);

    $services->alias(FinderFactoryInterface::class, FinderFactory::class);

    $services->load('Runalyze\Migrations\\', __DIR__ . '/../migrations/*')
        ->bind('$DatabasePrefix', '%app.database_prefix%');

    $services->set(ClimbFinder::class);
    $services->set(ClimbScoreCalculator::class);
    $services->set(FietsIndex::class);

    $services->load('Runalyze\Bundle\CoreBundle\EventListener\\', __DIR__ . '/../src/CoreBundle/EventListener/*.php')
        ->exclude(__DIR__ . '/../src/CoreBundle/EventListener/SecurityExceptionListener.php');

    $services->set(UserLocaleSynchronizer::class);

    $services->set(SupportedLocales::class);

    $services->set(Sha256SaltedEncoder::class);

    $services->set(UnsubscribeHashGenerator::class);

    $services->set(AccountChecker::class);

    $services->set(AdministrationVoter::class);

    $services->set(ImpersonationVoter::class);

    $services->set(ApiTokenManager::class);

    $services->set(ApiAuthenticator::class)
        ->arg('$httpBasicAuthenticator', inline_service(HttpBasicAuthenticator::class)
            ->args(['Runalyze API', service('security.user.provider.concrete.runalyzeuser'), service('logger')]))
        ->arg('$userProvider', service('security.user.provider.concrete.runalyzeuser'));

    $services->set(SecretCipher::class)
        ->arg('$appSecret', '%app.secret%');

    $services->set(TotpAuthenticator::class);

    $services->set(TwoFactorManager::class);

    $services->set(TwoFactorEnrolment::class);

    $services->set(TwoFactorFormRenderer::class);

    $services->set(TwoFactorProvider::class)
        ->tag('scheb_two_factor.provider', [
            'alias' => TwoFactorProvider::NAME,
        ]);

    $services->set(ConsoleCommandRunner::class);

    $services->set(SystemHealthProvider::class);
    $services->set(WritableDirectories::class);
    $services->set(FailedJobManager::class);

    $services->set(AccountFiles::class);
    $services->set(AccountMailer::class);

    // Each registration holds the new account and its default sports and equipment.
    $services->set(Registration::class)->share(false);

    $services->set(FirstAdministrator::class);

    $services->set(AccountAccessManager::class);
    $services->set(ActivationMailSender::class);

    $services->set(QueryGroupFactory::class);

    $services->set(TrackChartData::class);

    $services->set(TerrainChartFactory::class);
    $services->set(ElevationInfoPresenter::class);

    $services->set(SearchFormOptions::class);

    $services->set('app.cache.legacy', FilesystemAdapter::class)
        ->arg('$namespace', 'legacy')
        ->arg('$directory', '%app.legacy_cache_directory%');

    $services->set(LegacyCache::class)
        ->arg('$cache', service('app.cache.legacy'));

    $services->set(EquipmentStatisticsUpdater::class)
        ->arg('$databasePrefix', '%app.database_prefix%');

    if (in_array($containerConfigurator->env(), ['dev', 'test', 'test_empty'], true)) {
        $services->set(LoadAccountData::class);
    }

    $services->load('Runalyze\Bundle\CoreBundle\EntityListener\\', __DIR__ . '/../src/CoreBundle/EntityListener/*.php');

    $services->load('Runalyze\Bundle\CoreBundle\Form\\', __DIR__ . '/../src/CoreBundle/Form/**/*Type.php');

    $services->set(AutomaticReloadFlagSetter::class);

    $services->set(PrivacyGuard::class);

    $services->set(ActivityContextFactory::class);
    $services->set(ActivityPresentationContextFactory::class)
        ->arg('$databasePrefix', '%app.database_prefix%');

    $services->set(ActivityShareMenu::class);

    $services->set(AgeGradeLookup::class);
    $services->set(HeartRateEnergyModelFactory::class);

    $services->set(DataSeriesRemover::class);

    $services->set(SharedActivityUrlGenerator::class);

    $services->load('Runalyze\Bundle\CoreBundle\Services\Configuration\\', __DIR__ . '/../src/CoreBundle/Services/Configuration/*.php');

    $services->set(HeartRateStatisticsUpdater::class);
    $services->set(RecalculationManager::class);

    $services->set(SportSelectionFactory::class);

    $services->set(UnitSystemFactory::class);

    $services->set('app.unit_system.distance', DistanceUnit::class)
        ->autoconfigure(false)
        ->share(false)
        ->factory([
            service(UnitSystemFactory::class),
            'getDistanceUnit',
        ]);

    $services->set('app.unit_system.elevation', DistanceUnit::class)
        ->autoconfigure(false)
        ->share(false)
        ->factory([
            service(UnitSystemFactory::class),
            'getElevationUnit',
        ]);

    $services->alias(DistanceUnit::class . ' $distanceUnit', 'app.unit_system.distance');

    $services->alias(DistanceUnit::class . ' $elevationUnit', 'app.unit_system.elevation');

    $services->set('app.unit_system.energy', EnergyUnit::class)
        ->autoconfigure(false)
        ->share(false)
        ->factory([
            service(UnitSystemFactory::class),
            'getEnergyUnit',
        ]);

    $services->alias(EnergyUnit::class . ' $energyUnit', 'app.unit_system.energy');

    $services->set('app.unit_system.temperature', TemperatureUnit::class)
        ->autoconfigure(false)
        ->share(false)
        ->factory([
            service(UnitSystemFactory::class),
            'getTemperatureUnit',
        ]);

    $services->alias(TemperatureUnit::class . ' $temperatureUnit', 'app.unit_system.temperature');

    $services->set('app.unit_system.wind_speed', PaceUnit::class)
        ->autoconfigure(false)
        ->share(false)
        ->factory([
            service(UnitSystemFactory::class),
            'getWindSpeedUnit',
        ]);

    $services->alias(PaceUnit::class . ' $velocityUnit', 'app.unit_system.wind_speed');

    $services->set('app.unit_system.weight', WeightUnit::class)
        ->autoconfigure(false)
        ->share(false)
        ->factory([
            service(UnitSystemFactory::class),
            'getWeightUnit',
        ]);

    $services->alias(WeightUnit::class . ' $weightUnit', 'app.unit_system.weight');

    $services->load('Runalyze\Bundle\CoreBundle\Twig\\', __DIR__ . '/../src/CoreBundle/Twig/*Extension.php');

    $services->set(GenerateJsonData::class);

    $services->set(GeneratePoster::class);

    $services->set(Availability::class);

    $services->set(FileHandler::class);

    $services->load('Runalyze\Bundle\CoreBundle\MessageHandler\\', __DIR__ . '/../src/CoreBundle/MessageHandler/*.php');

    $services->set(PosterGenerationStateResolver::class);

    $services->set(ActivityFeedRenderer::class);

    $services->set(FitConverter::class)
        ->arg('$PathToPerl', '%app.perl_path%')
        ->arg('$PathToFitPerlScript', '%kernel.project_dir%/call/perl/fittorunalyze.pl');

    $services->set(TtbinConverter::class)
        ->arg('$PathToConverter', '%kernel.project_dir%/%app.ttbin_path%');

    $services->load('Runalyze\Bundle\CoreBundle\Services\Import\\', __DIR__ . '/../src/CoreBundle/Services/Import/*.php')
        ->exclude(__DIR__ . '/../src/CoreBundle/Services/Import/{FileImportResult.php,FileImportResultCollection.php,TimezoneLookup.php,TimezoneLookupException.php,WeatherDataToActivityConverter.php}');

    $services->set(PausingHttpClient::class)
        ->arg('$client', service('external_provider.client'))
        ->arg('$cache', service('app.cache.external_providers'));

    $services->set(OpenWeatherMap::class)
        ->tag('runalyze.weather_strategy', [
            'priority' => 100,
        ])
        ->arg('$apiKey', '%app.openweathermap_api_key%')
        ->arg('$httpClient', service(PausingHttpClient::class))
        ->arg('$proxy', '%app.weather_proxy%')
        ->arg('$maxAgeInSeconds', '%app.weather_max_age_for_current_conditions%');

    $services->set(MeteostatNet::class)
        ->tag('runalyze.weather_strategy', [
            'priority' => 0,
        ])
        ->arg('$apiKey', '%app.meteostatnet_api_key%')
        ->arg('$httpClient', service(PausingHttpClient::class))
        ->arg('$proxy', '%app.weather_proxy%');

    $services->set(OpenMeteo::class)
        ->tag('runalyze.weather_strategy', [
            'priority' => -100,
        ])
        ->arg('$enabled', '%app.open_meteo_enabled%')
        ->arg('$proxy', '%app.weather_proxy%')
        ->arg('$httpClient', service(PausingHttpClient::class));

    $services->set(DatabaseCache::class)
        ->tag('runalyze.weather_strategy', [
            'priority' => 200,
        ]);

    $services->set(GeoTiff::class)
        ->tag('runalyze.elevation_strategy', [
            'priority' => 200,
        ])
        ->arg('$reader', service(GeoTiffReader::class));

    $services->set(Geonames::class)
        ->tag('runalyze.elevation_strategy', [
            'priority' => 100,
        ])
        ->arg('$username', '%app.geonames_username%')
        ->arg('$httpClient', service(PausingHttpClient::class));

    $services->alias(RouteNameEval::class, RouteNameEvalOsm::class);

    $services->set(OverpassClient::class);
    $services->set(RouteNameEvalOsm::class)
        ->arg('$Url', '%app.osm_overpass_url%')
        ->arg('$Proxy', '%app.osm_overpass_proxy%');

    $services->set(TimezoneLookup::class)
        ->arg('$SilentExceptions', true);

    $services->set(CompiledFilesClearer::class);
    $services->set(SensitiveUrlParameterProcessor::class);
    $services->set(SessionRequestProcessor::class);

    $services->set(DisposableDomainProvider::class);

    $services->load('Runalyze\\Bundle\\CoreBundle\\Validator\\Constraints\\', __DIR__ . '/../src/CoreBundle/Validator/Constraints/*Validator.php');
};
