<?php

namespace Runalyze\Bundle\CoreBundle\Controller\Internal\Service;

use DateTime;
use GuzzleHttp\Exception\BadResponseException;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Import\WeatherForecast;
use Runalyze\Parameter\Application\Timezone;
use Runalyze\Parser\Activity\Common\Data\WeatherData;
use Runalyze\Profile\Weather\Source\SourceInterface;
use Runalyze\Profile\Weather\Source\WeatherSourceProfile;
use Runalyze\Service\WeatherForecast\Exception\TooOldForCurrentConditionsException;
use Runalyze\Service\WeatherForecast\Location;
use Runalyze\Service\WeatherForecast\Strategy\DarkSky;
use Runalyze\Service\WeatherForecast\Strategy\DatabaseCache;
use Runalyze\Service\WeatherForecast\Strategy\MeteostatNet;
use Runalyze\Service\WeatherForecast\Strategy\OpenWeatherMap;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

#[Route(path: '/_internal/service/weather')]
class WeatherController extends AbstractController
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly WeatherForecast $weatherForecast,
        private readonly ConfigurationManager $configurationManager
    ) {}

    /**
     * @throws AccessDeniedException
     */
    #[Route(path: '', name: 'internal-service-weather', methods: ['GET'])]
    public function fetchWeatherDataAction(
        #[MapQueryParameter(flags: \FILTER_NULL_ON_FAILURE)]
        ?string $geohash = null,
        #[MapQueryParameter(flags: \FILTER_NULL_ON_FAILURE)]
        ?string $latlng = null,
        #[MapQueryParameter(flags: \FILTER_NULL_ON_FAILURE)]
        ?string $city = null,
        #[MapQueryParameter(flags: \FILTER_NULL_ON_FAILURE)]
        ?string $time = null,
        #[MapQueryParameter(flags: \FILTER_NULL_ON_FAILURE)]
        ?string $date = null,
        ?Account $account = null
    ): JsonResponse {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $location = $this->getLocationForRequest($geohash, $latlng, $city, $time, $date, $account);

        // #TSC: if no location is given, cancel.
        if (! $location->hasPosition()) {
            return new JsonResponse([
                'empty' => true,
                'location' => [
                    'name' => $location->getLocationName(),
                    'lat' => null,
                    'lng' => null,
                    'date' => $location->hasDateTime() ? $location->getDateTime()
                        ->format('c') : '',
                ],
                'source' => [
                    'id' => null,
                    'name' => '',
                ],
                'weatherid' => null,
                'temperature' => null,
                'wind_speed' => null,
                'wind_deg' => null,
                'humidity' => null,
                'pressure' => null,
            ]);
        }

        $weather = $this->weatherForecast->loadForecast($location) ?: new WeatherData();

        /** @var ?SourceInterface $source */
        $source = $weather->Source ? WeatherSourceProfile::get($weather->Source) : null;

        $response = [
            'empty' => $weather->isEmpty(),
            'location' => [
                'name' => $location->getLocationName(),
                'lat' => $location->getLatitude(),
                'lng' => $location->getLongitude(),
                'date' => $location->hasDateTime() ? $location->getDateTime()
                    ->format('c') : '',
            ],
            'source' => [
                'id' => $weather->Source,
                'name' => $source?->getAttribution($this->translator) ?? '',
            ],
            'weatherid' => $weather->InternalConditionId,
            'temperature' => $weather->Temperature,
            'wind_speed' => $weather->WindSpeed,
            'wind_deg' => $weather->WindDirection,
            'humidity' => $weather->Humidity,
            'pressure' => $weather->AirPressure,
        ];

        if ($weather->isEmpty()) {
            $response['sources'] = $this->buildSourceDiagnostics($this->weatherForecast);
        }

        return new JsonResponse($response);
    }

    /**
     * @return array<int, array{source: string, reason: string, detail: ?string}>
     */
    private function buildSourceDiagnostics(WeatherForecast $weatherForecastService): array
    {
        $reasons = $weatherForecastService->getLastAttemptReasons();
        $exceptions = $weatherForecastService->getLastAttemptExceptions();

        $sourceKeys = [
            DatabaseCache::class => 'cache',
            DarkSky::class => 'darksky',
            OpenWeatherMap::class => 'openweathermap',
            MeteostatNet::class => 'meteostatnet',
        ];

        $diagnostics = [];

        foreach ($reasons as $strategyClass => $reason) {
            $sourceKey = $sourceKeys[$strategyClass] ?? $strategyClass;

            if ($sourceKey === 'cache') {
                continue;
            }

            $detail = null;

            if ($reason === 'no_data' && isset($exceptions[$strategyClass])) {
                $reason = $this->classifyException($exceptions[$strategyClass]);
                $detail = $exceptions[$strategyClass]->getMessage();
            }

            $diagnostics[] = [
                'source' => $sourceKey,
                'reason' => $reason,
                'detail' => $detail,
            ];
        }

        return $diagnostics;
    }

    private function classifyException(Throwable $exception): string
    {
        if ($exception instanceof TooOldForCurrentConditionsException) {
            return 'too_old';
        }

        if ($exception instanceof HttpExceptionInterface) {
            $statusCode = $exception->getResponse()->getStatusCode();
        } elseif ($exception instanceof BadResponseException) {
            $response = $exception->getResponse();

            if ($response === null) {
                return 'request_failed';
            }

            $statusCode = $response->getStatusCode();
        } else {
            return 'request_failed';
        }

        if (in_array($statusCode, [401, 403], true)) {
            return 'auth_failed';
        }

        return $statusCode === 429 ? 'rate_limited' : 'request_failed';
    }

    private function getLocationForRequest(
        ?string $geohash,
        ?string $latlng,
        ?string $city,
        ?string $time,
        ?string $date,
        ?Account $account = null
    ): Location {
        $location = new Location();

        if ($geohash !== null) {
            $location->setGeohash($geohash);
        } elseif ($latlng !== null) {
            $coordinates = explode(',', $latlng);

            if (count($coordinates) === 2) {
                $location->setPosition((float) $coordinates[0], (float) $coordinates[1]);
            }
        }

        if ($city !== null) {
            $location->setLocationName($city);
        } elseif (! $location->hasPosition()) {
            $location->setLocationName($this->configurationManager->getList($account)->get('activity-form.PLZ'));
        }

        if ($time !== null && is_numeric($time)) {
            $location->setDateTime(new DateTime('@' . $time));
        } elseif ($date !== null && strtotime($date) !== false) {
            $location->setDateTime(new DateTime($date));
        }

        // #TSC set also the timezone for fetch historical time based data
        $timezone = $account->getTimezone();
        $timezoneName = Timezone::getFullNameByEnum($timezone);
        $location->setTimezone($timezoneName);

        return $location;
    }
}
