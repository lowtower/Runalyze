<?php

declare(strict_types=1);

namespace App\Tests\Controller\Internal\Service;

use App\Component\Activity\Weather\WeatherCondition;
use App\Component\Activity\Weather\WeatherSource;
use App\Entity\Account;
use App\Entity\Weathercache;
use App\Services\WeatherForecast\Strategy\OpenWeatherMap;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class WeatherControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->getDefaultAccount();

        $this->getEntityManager()
            ->createQuery('DELETE FROM ' . Weathercache::class)->execute();
    }

    /**
     * @return array<string, mixed>
     * @param array<string, string|array<int, string>> $query
     */
    private function requestWeatherData(Account $account, array $query = []): array
    {
        $this->loginClient($this->Client, $account, 'default');
        $this->Client->request('GET', '/_internal/service/weather?' . http_build_query($query));

        $this->isSuccessful($this->Client->getResponse());

        return json_decode((string) $this->Client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function testFetchWeatherDataActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/_internal/service/weather?city=Berlin');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testFetchWeatherDataActionReturnsEmptyPositionResponseWhenNoPositionCanBeDetermined(): void
    {
        $data = $this->requestWeatherData($this->Account, [
            'city' => 'Berlin',
        ]);

        $this->assertSame(
            [
                'empty' => true,
                'location' => [
                    'name' => 'Berlin',
                    'lat' => null,
                    'lng' => null,
                    'date' => '',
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
            ],
            $data,
            'When no position is available, the response must not contain a "sources" key - that is only added once a position exists but no weather data could be found for it.'
        );
    }

    public function testFetchWeatherDataActionIgnoresMalformedLatLngAndFallsBackToNoPositionResponse(): void
    {
        $data = $this->requestWeatherData($this->Account, [
            'city' => 'Berlin',
            'latlng' => '52.5',
        ]);

        $this->assertTrue($data['empty']);
        $this->assertNull($data['location']['lat']);
        $this->assertNull($data['location']['lng']);
        $this->assertArrayNotHasKey('sources', $data);
    }

    /**
     * @throws \Exception
     */
    public function testFetchWeatherDataActionReturnsSourceDiagnosticsWhenPositionIsKnownButNoForecastIsAvailable(): void
    {
        $data = $this->requestWeatherData($this->Account, [
            'city' => 'Berlin',
            'latlng' => '52.5,13.4',
        ]);

        $this->assertTrue($data['empty']);
        $this->assertSame('Berlin', $data['location']['name']);
        $this->assertEqualsWithDelta(52.5, $data['location']['lat'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(13.4, $data['location']['lng'], PHP_FLOAT_EPSILON);

        $this->assertArrayHasKey('sources', $data);
        $this->assertSame(
            [
                [
                    'source' => 'openweathermap',
                    'reason' => 'not_possible',
                ],
                [
                    'source' => 'meteostatnet',
                    'reason' => 'not_possible',
                ],
                [
                    'source' => 'openmeteo',
                    'reason' => 'not_possible',
                ],
            ],
            $data['sources'],
            'Without configured providers in the test environment, all external strategies must report '
            . '"not_possible" and the cache strategy must be filtered out entirely.'
        );
    }

    public function testProviderErrorIsReportedWithoutRevealingTheApiKey(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        self::getContainer()->set(OpenWeatherMap::class, new OpenWeatherMap(
            'secret-api-key',
            null,
            new MockHttpClient(new MockResponse('Unauthorized', [
                'http_code' => 401,
            ]))
        ));

        $this->Client->request('GET', '/_internal/service/weather?' . http_build_query([
            'latlng' => '52.5,13.4',
            'time' => time(),
        ]));

        $content = (string) $this->Client->getResponse()->getContent();
        $this->assertStringNotContainsString('secret-api-key', $content);
        $this->assertSame([
            'source' => 'openweathermap',
            'reason' => 'auth_failed',
        ], json_decode($content, true, flags: JSON_THROW_ON_ERROR)['sources'][0]);
    }

    #[TestWith([WeatherSource::OpenWeatherMap->value, 'ODbL'])]
    #[TestWith([WeatherSource::DatabaseCache->value, 'internal database'])]
    #[TestWith([WeatherSource::DarkSky->value, 'Powered by Dark Sky'])]
    #[TestWith([WeatherSource::MeteostatNet->value, 'https://meteostat.net/docs/providers'])]
    #[TestWith([WeatherSource::OpenMeteo->value, 'https://open-meteo.com/'])]
    #[TestWith([255, ''])]
    #[TestWith([null, ''])]
    public function testFetchWeatherDataActionReturnsCachedWeatherData(?int $source, string $credit): void
    {
        $cache = new Weathercache()
            ->setGeohash('u1xjn3n74zxv')
            ->setTime(1234567890)
            ->setTemperature(10)
            ->setWindSpeed(25)
            ->setWindDeg(302)
            ->setHumidity(86)
            ->setPressure(1033)
            ->setWeatherid(WeatherCondition::Cloudy->value)
            ->setWeatherSource($source);

        $this->getEntityManager()->persist($cache);
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        $data = $this->requestWeatherData($this->Account, [
            'geohash' => 'u1xjn3n74zxv',
            'time' => '1234567890',
        ]);

        $this->assertFalse($data['empty']);
        $this->assertSame($source, $data['source']['id']);
        if ($credit === '') {
            $this->assertSame('', $data['source']['name']);
        } else {
            $this->assertStringContainsString($credit, $data['source']['name']);
        }
        $this->assertSame(WeatherCondition::Cloudy->value, $data['weatherid']);
        $this->assertSame(10, $data['temperature']);
        $this->assertSame(25, $data['wind_speed']);
        $this->assertSame(302, $data['wind_deg']);
        $this->assertSame(86, $data['humidity']);
        $this->assertSame(1033, $data['pressure']);
        $this->assertArrayNotHasKey('sources', $data);
    }

    public function testFetchWeatherDataActionIgnoresInvalidDateQueryParameterInsteadOfFailing(): void
    {
        $data = $this->requestWeatherData($this->Account, [
            'city' => 'Berlin',
            'latlng' => '52.5,13.4',
            'date' => 'this-is-not-a-valid-date',
        ]);

        $this->assertSame('', $data['location']['date']);
    }

    public function testFetchWeatherDataActionIgnoresNonNumericTimeQueryParameterInsteadOfFailing(): void
    {
        $data = $this->requestWeatherData($this->Account, [
            'city' => 'Berlin',
            'latlng' => '52.5,13.4',
            'time' => 'not-numeric',
        ]);

        $this->assertSame('', $data['location']['date']);
    }

    public function testFetchWeatherDataActionUsesValidNumericTimeQueryParameter(): void
    {
        $timestamp = 1700000000;

        $data = $this->requestWeatherData($this->Account, [
            'city' => 'Berlin',
            'latlng' => '52.5,13.4',
            'time' => (string) $timestamp,
        ]);

        $this->assertSame(
            new \DateTime('@' . $timestamp)->format('c'),
            $data['location']['date']
        );
    }

    public function testFetchWeatherDataActionIgnoresArrayQueryParameters(): void
    {
        $data = $this->requestWeatherData($this->Account, [
            'geohash' => ['u1xjn3n74zxv'],
            'city' => 'Berlin',
            'latlng' => ['52.5', '13.4'],
            'time' => ['1700000000'],
            'date' => ['2023-11-14'],
        ]);

        $this->assertTrue($data['empty']);
        $this->assertSame('Berlin', $data['location']['name']);
        $this->assertNull($data['location']['lat']);
        $this->assertNull($data['location']['lng']);
        $this->assertSame('', $data['location']['date']);
    }
}
