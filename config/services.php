<?php

declare(strict_types=1);

use App\Component\Tool\Backup\FinderFactory;
use App\Component\Tool\Backup\FinderFactoryInterface;
use App\Component\Unit\DistanceUnit;
use App\Component\Unit\EnergyUnit;
use App\Component\Unit\PaceUnit;
use App\Component\Unit\TemperatureUnit;
use App\Component\Unit\WeightUnit;
use App\Security\Api\ApiAuthenticator;
use App\Services\DoctrinePluginConfigurationStorage;
use App\Services\Import\TimezoneLookup;
use App\Services\PluginConfigurationStorageInterface;
use App\Services\RouteNameEvaluation\RouteNameEval;
use App\Services\RouteNameEvaluation\RouteNameEvalOsm;
use App\Services\UnitSystemFactory;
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

    $parameters->set('app.terrain_tiles_download', '%env(bool:TERRAIN_TILES_DOWNLOAD)%');

    $parameters->set('app.terrain_tiles_url', '%env(string:TERRAIN_TILES_URL)%');

    $parameters->set('app.osm_overpass_url', '%env(string:OSM_OVERPASS_URL)%');

    $parameters->set('app.osm_overpass_proxy', '%env(string:OSM_OVERPASS_PROXY)%');

    $parameters->set('app.fit_decoder_path', '%env(string:FIT_DECODER_PATH)%');

    $parameters->set('app.perl_path', '%env(string:PERL_PATH)%');

    $parameters->set('app.python3_path', '%env(string:PYTHON3_PATH)%');

    $parameters->set('app.rsvg_path', '%env(string:RSVG_PATH)%');

    $parameters->set('app.ttbin_path', '%env(string:TTBIN_PATH)%');

    $parameters->set('app.sqlite_mod_spatialite', '%env(string:SQLITE_MOD_SPATIALITE)%');

    $parameters->set('app.data_directory', '%kernel.project_dir%/data');

    $parameters->set('app.terms_of_use_path', in_array($containerConfigurator->env(), ['test', 'test_empty'], true)
        ? '%kernel.cache_dir%/terms-of-use%env(string:default::TEST_TOKEN)%.json'
        : '%app.data_directory%/terms-of-use.json');

    $parameters->set('app.privacy_policy_path', in_array($containerConfigurator->env(), ['test', 'test_empty'], true)
        ? '%kernel.cache_dir%/privacy-policy%env(string:default::TEST_TOKEN)%.json'
        : '%app.data_directory%/privacy-policy.json');

    $services = $containerConfigurator->services();

    $services->defaults()
        ->autowire(true)
        ->autoconfigure(true);

    $services->load('App\\', __DIR__ . '/../src/')
        ->exclude([
            __DIR__ . '/../src/{DataFixtures,DependencyInjection,Entity,Kernel.php}',
        ]);

    $services->load('Runalyze\\Plugins\\', __DIR__ . '/../plugins/{Panels,Statistics}/*/Controller/**/*.php');

    $containerConfigurator->import(__DIR__ . '/../plugins/{Panels,Statistics}/*/config/services.php');

    $services->alias(PluginConfigurationStorageInterface::class, DoctrinePluginConfigurationStorage::class);

    $services->load('Runalyze\Bundle\GlossaryBundle\Controller\\', __DIR__ . '/../vendor/runalyze/glossary/Controller');

    $services->alias(FinderFactoryInterface::class, FinderFactory::class);

    $services->load('Runalyze\Migrations\\', __DIR__ . '/../migrations/*')
        ->bind('$DatabasePrefix', '%app.database_prefix%');

    $services->set(ApiAuthenticator::class)
        ->arg('$httpBasicAuthenticator', inline_service(HttpBasicAuthenticator::class)
            ->args(['Runalyze API', service('security.user.provider.concrete.runalyzeuser'), service('logger')]))
        ->arg('$userProvider', service('security.user.provider.concrete.runalyzeuser'));

    if (in_array($containerConfigurator->env(), ['dev', 'test', 'test_empty'], true)) {
        $services->set(LoadAccountData::class);
    }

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

    $services->alias(RouteNameEval::class, RouteNameEvalOsm::class);

    $services->set(TimezoneLookup::class)
        ->arg('$SilentExceptions', true);
};
