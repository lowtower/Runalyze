<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Config;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Services\ElevationCorrection\Strategy\Geonames;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Location;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\MeteostatNet;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\OpenMeteo;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\OpenWeatherMap;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\StrategyInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[Group('requiresKernel')]
final class ExternalProviderClientTest extends KernelTestCase
{
    /**
     * @param MockResponse|iterable<MockResponse>|Closure $responses
     */
    private function mockTransport(MockResponse|iterable|Closure $responses): MockHttpClient
    {
        self::bootKernel();
        $transport = new MockHttpClient($responses);
        self::getContainer()->set('http_client.transport', $transport);

        return $transport;
    }

    private function requestFrom(string $provider): void
    {
        $service = self::getContainer()->get($provider);

        if ($service instanceof Geonames) {
            $service->loadAltitudeData([49.45], [7.75]);

            return;
        }

        $this->assertInstanceOf(StrategyInterface::class, $service);
        $location = new Location();
        $location->setPosition(49.45, 7.75);
        $location->setDateTime(new \DateTime());
        $service->loadForecast($location);
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function provideProviders(): iterable
    {
        yield 'OpenWeatherMap' => [OpenWeatherMap::class];
        yield 'Meteostat' => [MeteostatNet::class];
        yield 'Open-Meteo' => [OpenMeteo::class];
        yield 'GeoNames' => [Geonames::class];
    }

    #[DataProvider('provideProviders')]
    public function testRequestsAreLimitedInTime(string $provider): void
    {
        $limits = [];
        $this->mockTransport(static function (string $method, string $url, array $options) use (&$limits): MockResponse {
            $limits[] = [$options['max_connect_duration'], $options['timeout'], $options['max_duration']];

            return new MockResponse('{}');
        });

        $this->requestFrom($provider);

        $this->assertEquals([[5, 8, 10]], $limits);
    }

    #[DataProvider('provideProviders')]
    public function testUnreachableProviderIsRequestedOnlyTwice(string $provider): void
    {
        $transport = $this->mockTransport(static fn (): MockResponse => new MockResponse('', [
            'error' => 'Connection refused',
        ]));

        $this->requestFrom($provider);

        $this->assertSame(2, $transport->getRequestsCount());
    }

    #[DataProvider('provideProviders')]
    public function testUnreachableProviderIsNotRequestedForTheNextActivity(string $provider): void
    {
        $transport = $this->mockTransport(static fn (): MockResponse => new MockResponse('', [
            'error' => 'Connection refused',
        ]));

        $this->requestFrom($provider);
        $this->requestFrom($provider);

        $this->assertSame(2, $transport->getRequestsCount());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function provideStatusCodesWithoutRetry(): iterable
    {
        yield 'invalid credentials' => [401];
        yield 'rate limit' => [429];
        yield 'maintenance' => [503];
    }

    #[DataProvider('provideStatusCodesWithoutRetry')]
    public function testRetryDelayDemandedByTheProviderIsNotAwaited(int $statusCode): void
    {
        $transport = $this->mockTransport(static fn (): MockResponse => new MockResponse('', [
            'http_code' => $statusCode,
            'response_headers' => [
                'retry-after' => '3600',
            ],
        ]));

        $this->requestFrom(Geonames::class);

        $this->assertSame(1, $transport->getRequestsCount());
    }

    public function testElevationIsReturnedAfterTemporaryFailure(): void
    {
        $this->mockTransport([
            new MockResponse('', [
                'http_code' => 502,
            ]),
            new MockResponse('{"geonames":[{"srtm3":237}]}'),
        ]);
        $geonames = self::getContainer()->get(Geonames::class);
        $this->assertInstanceOf(Geonames::class, $geonames);

        $this->assertSame([237], $geonames->loadAltitudeData([49.45], [7.75]));
    }
}
