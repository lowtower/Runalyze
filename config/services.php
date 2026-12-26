<?php

declare(strict_types=1);

use App\Bridge\Activity\Calculation\ClimbFinder;
use App\Bridge\Activity\Calculation\ClimbScoreCalculator;
use App\Bridge\Activity\Calculation\FietsIndex;
use App\Component\Account\AccountAccessManager;
use App\Component\Account\ActivationMailSender;
use App\Component\Account\FirstAdministrator;
use App\Component\Account\Registration;
use App\Component\Activity\ElevationInfoPresenter;
use App\Component\Chart\Activity\TerrainChartFactory;
use App\Component\Chart\Activity\TrackChartData;
use App\Component\Dataset\DatasetConfigurationLoader;
use App\Component\Search\SearchFormOptions;
use App\Component\Tool\Anova\QueryGroup\QueryGroupFactory;
use App\Component\Tool\Backup\FinderFactory;
use App\Component\Tool\Backup\FinderFactoryInterface;
use App\Component\Tool\DatabaseCleanup\EquipmentStatisticsUpdater;
use App\Component\Tool\Poster\Availability;
use App\Component\Tool\Poster\FileHandler;
use App\Component\Tool\Poster\GenerateJsonData;
use App\Component\Tool\Poster\GeneratePoster;
use App\Component\Tool\Poster\PosterGenerationStateResolver;
use App\Component\Unit\DistanceUnit;
use App\Component\Unit\EnergyUnit;
use App\Component\Unit\PaceUnit;
use App\Component\Unit\TemperatureUnit;
use App\Component\Unit\WeightUnit;
use App\Console\ConsoleCommandRunner;
use App\Plugin\Panel\PanelRegistry;
use App\Plugin\Statistics\StatisticsFilterFactory;
use App\Plugin\Statistics\StatisticsRegistry;
use App\Security\AdministrationVoter;
use App\Security\Api\ApiAuthenticator;
use App\Security\Api\ApiTokenManager;
use App\Security\ImpersonationVoter;
use App\Security\TwoFactor\SecretCipher;
use App\Security\TwoFactor\TotpAuthenticator;
use App\Security\TwoFactor\TwoFactorEnrolment;
use App\Security\TwoFactor\TwoFactorFormRenderer;
use App\Security\TwoFactor\TwoFactorManager;
use App\Security\TwoFactor\TwoFactorProvider;
use App\Services\AccountChecker;
use App\Services\AccountFiles;
use App\Services\AccountMailer;
use App\Services\Activity\ActivityContextFactory;
use App\Services\Activity\ActivityFeedRenderer;
use App\Services\Activity\ActivityPresentationContextFactory;
use App\Services\Activity\ActivityShareMenu;
use App\Services\Activity\AgeGradeLookup;
use App\Services\Activity\DataSeriesRemover;
use App\Services\Activity\HeartRateEnergyModelFactory;
use App\Services\Activity\SharedActivityUrlGenerator;
use App\Services\AjaxLoginResponseFactory;
use App\Services\AutomaticReloadFlagSetter;
use App\Services\CompiledFilesClearer;
use App\Services\Dashboard\DashboardStatisticsProvider;
use App\Services\Dashboard\DataBrowserFactory;
use App\Services\DisposableDomainProvider;
use App\Services\DoctrinePluginConfigurationStorage;
use App\Services\ElevationCorrection\Strategy\Geonames;
use App\Services\ElevationCorrection\Strategy\GeoTiff;
use App\Services\FailedJobs\FailedJobManager;
use App\Services\HeartRateStatisticsUpdater;
use App\Services\Import\Converter\FitConverter;
use App\Services\Import\Converter\TtbinConverter;
use App\Services\Import\GeoTiffReader;
use App\Services\Import\TimezoneLookup;
use App\Services\OverpassClient;
use App\Services\PausingHttpClient;
use App\Services\PluginConfigurationStorageInterface;
use App\Services\PluginDiscovery;
use App\Services\PluginInstallationManager;
use App\Services\PluginSettingsProvider;
use App\Services\PrivacyGuard;
use App\Services\Recalculation\RecalculationManager;
use App\Services\RouteNameEvaluation\RouteNameEval;
use App\Services\RouteNameEvaluation\RouteNameEvalOsm;
use App\Services\Selection\SportSelectionFactory;
use App\Services\SensitiveUrlParameterProcessor;
use App\Services\SessionRequestProcessor;
use App\Services\Sha256SaltedEncoder;
use App\Services\SharedAthleteStatisticsProvider;
use App\Services\SumPlotFactory;
use App\Services\SupportedLocales;
use App\Services\SystemHealthProvider;
use App\Services\UnitSystemFactory;
use App\Services\UnsubscribeHashGenerator;
use App\Services\UserLocaleSynchronizer;
use App\Services\WeatherForecast\Strategy\DatabaseCache;
use App\Services\WeatherForecast\Strategy\MeteostatNet;
use App\Services\WeatherForecast\Strategy\OpenMeteo;
use App\Services\WeatherForecast\Strategy\OpenWeatherMap;
use App\Services\WritableDirectories;
use App\Tests\DataFixtures\ORM\LoadAccountData;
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

    $services = $containerConfigurator->services();

    $services->defaults()
        ->autowire(true)
        ->autoconfigure(true);

    $services->set(DoctrinePluginConfigurationStorage::class);

    $services->set(AjaxLoginResponseFactory::class);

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

    $services->load('App\Controller\\', __DIR__ . '/../src/Controller');

    $services->load('Runalyze\Bundle\GlossaryBundle\Controller\\', __DIR__ . '/../vendor/runalyze/glossary/Controller');

    $services->load('App\Command\\', __DIR__ . '/../src/Command');

    $services->load('App\Repository\\', __DIR__ . '/../src/Repository');

    $services->set(FinderFactory::class);

    $services->alias(FinderFactoryInterface::class, FinderFactory::class);

    $services->load('Runalyze\Migrations\\', __DIR__ . '/../migrations/*')
        ->bind('$DatabasePrefix', '%app.database_prefix%');

    $services->set(ClimbFinder::class);
    $services->set(ClimbScoreCalculator::class);
    $services->set(FietsIndex::class);

    $services->load('App\EventListener\\', __DIR__ . '/../src/EventListener/*.php')
        ->exclude(__DIR__ . '/../src/EventListener/SecurityExceptionListener.php');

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

    $services->set(EquipmentStatisticsUpdater::class)
        ->arg('$databasePrefix', '%app.database_prefix%');

    if (in_array($containerConfigurator->env(), ['dev', 'test', 'test_empty'], true)) {
        $services->set(LoadAccountData::class);
    }

    $services->load('App\EntityListener\\', __DIR__ . '/../src/EntityListener/*.php');

    $services->load('App\Form\\', __DIR__ . '/../src/Form/**/*Type.php');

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

    $services->load('App\Services\Configuration\\', __DIR__ . '/../src/Services/Configuration/*.php');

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

    $services->load('App\Twig\\', __DIR__ . '/../src/Twig/*Extension.php');

    $services->set(GenerateJsonData::class);

    $services->set(GeneratePoster::class);

    $services->set(Availability::class);

    $services->set(FileHandler::class);

    $services->load('App\MessageHandler\\', __DIR__ . '/../src/MessageHandler/*.php');

    $services->set(PosterGenerationStateResolver::class);

    $services->set(ActivityFeedRenderer::class);

    $services->set(FitConverter::class)
        ->arg('$PathToPerl', '%app.perl_path%')
        ->arg('$PathToFitPerlScript', '%kernel.project_dir%/call/perl/fittorunalyze.pl');

    $services->set(TtbinConverter::class)
        ->arg('$PathToConverter', '%kernel.project_dir%/%app.ttbin_path%');

    $services->load('App\Services\Import\\', __DIR__ . '/../src/Services/Import/*.php')
        ->exclude(__DIR__ . '/../src/Services/Import/{FileImportResult.php,FileImportResultCollection.php,TimezoneLookup.php,TimezoneLookupException.php,WeatherDataToActivityConverter.php}');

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

    $services->load('App\\Validator\\Constraints\\', __DIR__ . '/../src/Validator/Constraints/*Validator.php');
};
