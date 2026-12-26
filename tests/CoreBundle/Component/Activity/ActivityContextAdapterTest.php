<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use DateTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Account\TimezoneIds;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityContextAdapter;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Import\WeatherForecast;
use Runalyze\Bundle\CoreBundle\Services\RouteNameEvaluation\RouteNameEval;
use Runalyze\Bundle\CoreBundle\Services\RouteNameEvaluation\RouteNameEvalResult;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\DatabaseCacheInterface;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Location;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\MeteostatNet;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy\OpenWeatherMap;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class ActivityContextAdapterTest extends TestCase
{
    private function createAdapter(
        ActivityContext $context,
        ?WeatherForecast $weatherForecast = null,
        ?TrainingRepository $trainingRepository = null,
        ?RouteNameEval $routeNameEval = null
    ): ActivityContextAdapter {
        return new ActivityContextAdapter($context, $weatherForecast ?? $this->createStub(WeatherForecast::class), $trainingRepository ?? $this->createStub(TrainingRepository::class), $routeNameEval ?? $this->createStub(RouteNameEval::class));
    }

    public function testGuessWeatherConditionsDoesNothingWhenSportIsNotOutside(): void
    {
        $sport = $this->createStub(Sport::class);
        $sport->method('getOutside')
            ->willReturn(false);

        // Stays a mock: it has expectations (never)
        $activity = $this->createMock(Training::class);
        $activity->method('getSport')
            ->willReturn($sport);
        $activity->expects($this->never())
            ->method('getTime');
        $activity->expects($this->never())
            ->method('getElapsedTime');

        $context = new ActivityContext($activity);

        $weatherForecast = $this->createMock(WeatherForecast::class);
        $weatherForecast->expects($this->never())
            ->method('loadForecast');

        $adapter = $this->createAdapter($context, $weatherForecast);

        $account = $this->createStub(Account::class);

        $adapter->guessWeatherConditions('Wolfsburg', $account);
    }

    /**
     * @return iterable<string, array{int, string, ?int, string}>
     */
    public static function provideLocalStartTimes(): iterable
    {
        yield 'summer in Berlin' => [TimezoneIds::idOf('Europe/Berlin'), '2025-07-10 10:00:00', 120, '2025-07-10 08:15:00'];
        yield 'winter in Berlin' => [TimezoneIds::idOf('Europe/Berlin'), '2025-01-10 10:00:00', 60, '2025-01-10 09:15:00'];
        yield 'summer in New York' => [TimezoneIds::idOf('America/New_York'), '2025-07-10 10:00:00', -240, '2025-07-10 14:15:00'];
        yield 'abroad' => [TimezoneIds::idOf('Europe/Berlin'), '2025-07-10 10:00:00', -240, '2025-07-10 14:15:00'];
        yield 'unknown offset in summer' => [TimezoneIds::idOf('Europe/Berlin'), '2025-07-10 10:00:00', null, '2025-07-10 08:15:00'];
        yield 'unknown offset in winter' => [TimezoneIds::idOf('America/New_York'), '2025-01-10 10:00:00', null, '2025-01-10 15:15:00'];
    }

    #[DataProvider('provideLocalStartTimes')]
    public function testWeatherIsLookedUpForTheActualMidpointOfTheActivity(
        int $accountTimezone,
        string $localStart,
        ?int $timezoneOffset,
        string $expectedMidpointInUtc
    ): void {
        $activity = new Training()
            ->setSport(new Sport()->setOutside(true))
            ->setTime(LocalTime::fromString($localStart)->getTimestamp())
            ->setTimezoneOffset($timezoneOffset)
            ->setElapsedTime(1800);
        $account = new Account(1_700_000_000);
        $account->setTimezone($accountTimezone);

        $weatherForecast = $this->createMock(WeatherForecast::class);
        $weatherForecast->expects($this->once())
            ->method('loadForecast')
            ->willReturnCallback(function (Location $location) use ($expectedMidpointInUtc): null {
                $this->assertSame($expectedMidpointInUtc, gmdate('Y-m-d H:i:s', (int) $location->getTimestamp()));
                $this->assertSame('Wolfsburg', $location->getLocationName());

                return null;
            });

        $this->createAdapter(new ActivityContext($activity), $weatherForecast)
            ->guessWeatherConditions('Wolfsburg', $account);
    }

    public function testActivityFinishedHoursAgoDoesNotGetTheCurrentWeather(): void
    {
        $activity = new Training()
            ->setSport(new Sport()->setOutside(true))
            ->setTime(LocalTime::fromServerTime(time() - 9000)->getTimestamp())
            ->setTimezoneOffset(intdiv(new DateTime()->getOffset(), 60))
            ->setElapsedTime(0);
        $currentWeather = new OpenWeatherMap('test-api-key', null, new MockHttpClient(new MockResponse('{"main":{"temp":283.15}}')));

        $this->createAdapter(new ActivityContext($activity), new WeatherForecast([$currentWeather], $this->createStub(DatabaseCacheInterface::class)))
            ->guessWeatherConditions('Wolfsburg', new Account(1_700_000_000));

        $this->assertNull($activity->getTemperature());
    }

    public function testActivityWithoutPositionIsImportedWithoutWeatherOfMeteostat(): void
    {
        $activity = new Training()
            ->setSport(new Sport()->setOutside(true))
            ->setTime(1_700_000_000);
        $client = new MockHttpClient();
        $weatherForecast = new WeatherForecast([new MeteostatNet('test-api-key', null, $client)], $this->createStub(DatabaseCacheInterface::class));

        $this->createAdapter(new ActivityContext($activity), $weatherForecast)
            ->guessWeatherConditions('Wolfsburg', new Account(1_700_000_000));

        $this->assertNull($activity->getTemperature());
        $this->assertSame([
            MeteostatNet::class => 'no_data',
        ], $weatherForecast->getLastAttemptReasons());
        $this->assertSame(0, $client->getRequestsCount());
    }

    public function testGuessRouteDetailsReturnsFalseWhenActivityHasNoRoute(): void
    {
        $activity = $this->createMock(Training::class);
        $activity->method('hasRoute')
            ->willReturn(false);
        $activity->expects($this->never())
            ->method('setRouteName');
        $activity->expects($this->never())
            ->method('setNotes');

        $context = new ActivityContext($activity);

        $routeNameEval = $this->createMock(RouteNameEval::class);
        $routeNameEval->expects($this->never())
            ->method('evaluate');

        $adapter = $this->createAdapter($context, null, null, $routeNameEval);

        $this->assertFalse($adapter->guessRouteDetails());
    }

    public function testGuessRouteDetailsReturnsFalseWhenRouteHasNoGeohashes(): void
    {
        $route = $this->createStub(Route::class);
        $route->method('hasGeohashes')
            ->willReturn(false);

        $activity = $this->createMock(Training::class);
        $activity->method('hasRoute')
            ->willReturn(true);
        $activity->method('getRoute')
            ->willReturn($route);
        $activity->expects($this->never())
            ->method('setRouteName');

        $context = new ActivityContext($activity);

        $routeNameEval = $this->createMock(RouteNameEval::class);
        $routeNameEval->expects($this->never())
            ->method('evaluate');

        $adapter = $this->createAdapter($context, null, null, $routeNameEval);

        $this->assertFalse($adapter->guessRouteDetails());
    }

    public function testGuessRouteDetailsReturnsFalseWhenEvaluationYieldsNoResult(): void
    {
        $route = $this->createStub(Route::class);
        $route->method('hasGeohashes')
            ->willReturn(true);

        $sport = $this->createStub(Sport::class);

        $activity = $this->createMock(Training::class);
        $activity->method('hasRoute')
            ->willReturn(true);
        $activity->method('getRoute')
            ->willReturn($route);
        $activity->method('getSport')
            ->willReturn($sport);
        $activity->method('getDistance')
            ->willReturn(10.0);
        $activity->expects($this->never())
            ->method('setRouteName');
        $activity->expects($this->never())
            ->method('setNotes');

        $context = new ActivityContext($activity);

        // Was method()->with() only. expects(once()) makes it a real expectation.
        $routeNameEval = $this->createMock(RouteNameEval::class);
        $routeNameEval->expects($this->once())
            ->method('evaluate')
            ->with($sport, $route, 10.0)
            ->willReturn(null);

        $adapter = $this->createAdapter($context, null, null, $routeNameEval);

        $this->assertFalse($adapter->guessRouteDetails());
    }

    public function testGuessRouteDetailsSetsRouteNameAndNotesWhenEvaluationSucceeds(): void
    {
        $route = $this->createStub(Route::class);
        $route->method('hasGeohashes')
            ->willReturn(true);

        $sport = $this->createStub(Sport::class);

        $activity = $this->createMock(Training::class);
        $activity->method('hasRoute')
            ->willReturn(true);
        $activity->method('getRoute')
            ->willReturn($route);
        $activity->method('getSport')
            ->willReturn($sport);
        $activity->method('getDistance')
            ->willReturn(21.1);
        $activity->method('getNotes')
            ->willReturn('existing note');

        $activity->expects($this->once())
            ->method('setRouteName')
            ->with('Nice Trail Names');

        $activity->expects($this->once())
            ->method('setNotes')
            ->with('existing note + auto notes');

        $context = new ActivityContext($activity);

        // Was method()->with() only. expects(once()) makes it a real expectation.
        $result = $this->createMock(RouteNameEvalResult::class);
        $result->method('getNames')
            ->willReturn('Nice Trail Names');
        $result->expects($this->once())
            ->method('appendNotes')
            ->with('existing note')
            ->willReturn('existing note + auto notes');

        $routeNameEval = $this->createMock(RouteNameEval::class);
        $routeNameEval->expects($this->once())
            ->method('evaluate')
            ->with($sport, $route, 21.1)
            ->willReturn($result);

        $adapter = $this->createAdapter($context, null, null, $routeNameEval);

        $this->assertTrue($adapter->guessRouteDetails());
    }

    public function testIsPossibleDuplicateQueriesTrainingRepository(): void
    {
        $activity = new Training()->setTime(1700000000);
        $context = new ActivityContext($activity);

        $trainingRepository = $this->createMock(TrainingRepository::class);
        $trainingRepository->expects($this->once())
            ->method('isPossibleDuplicate')
            ->with($activity)
            ->willReturn(true);

        $adapter = $this->createAdapter($context, null, $trainingRepository);

        $this->assertTrue($adapter->isPossibleDuplicate());
    }

    public function testIsPossibleDuplicateReturnsFalseWhenRepositoryReportsNoMatch(): void
    {
        $activity = new Training()->setTime(1700000000);
        $context = new ActivityContext($activity);

        // Was method()->with() only. expects(once()) makes it a real expectation.
        $trainingRepository = $this->createMock(TrainingRepository::class);
        $trainingRepository->expects($this->once())
            ->method('isPossibleDuplicate')
            ->with($activity)
            ->willReturn(false);

        $adapter = $this->createAdapter($context, null, $trainingRepository);

        $this->assertFalse($adapter->isPossibleDuplicate());
    }

    public function testIsPossibleDuplicateSetsActivityIdFromTimestampWhenNotAlreadySet(): void
    {
        $activity = new Training()->setTime(1700000123);
        $this->assertNull($activity->getActivityId());

        $context = new ActivityContext($activity);

        $trainingRepository = $this->createMock(TrainingRepository::class);
        $trainingRepository->expects($this->once())
            ->method('isPossibleDuplicate')
            ->with($this->callback(static fn (Training $passedActivity): bool => $passedActivity->getActivityId() !== null))
            ->willReturn(false);

        $adapter = $this->createAdapter($context, null, $trainingRepository);
        $adapter->isPossibleDuplicate();

        $this->assertSame((int) floor(1700000123 / 60.0) * 60, $activity->getActivityId());
    }

    public function testIsPossibleDuplicateDoesNotOverwriteAnAlreadySetActivityId(): void
    {
        $activity = new Training()
            ->setTime(1700000123)
            ->setActivityId(42);

        $context = new ActivityContext($activity);

        $trainingRepository = $this->createStub(TrainingRepository::class);
        $trainingRepository->method('isPossibleDuplicate')
            ->willReturn(false);

        $adapter = $this->createAdapter($context, null, $trainingRepository);
        $adapter->isPossibleDuplicate();

        $this->assertSame(42, $activity->getActivityId());
    }

    public function testWeatherLookupUsesTheDefaultLocationWhenTheRouteHasNoValidPosition(): void
    {
        $route = new Route();
        $route->setGeohashes(['7zzzzzzzzzzz', '7zzzzzzzzzzz']);
        $activity = new Training();
        $activity->setSport(new Sport()->setOutside(true));
        $activity->setTime(1700000000);
        $activity->setElapsedTime(1800);

        $weatherForecast = $this->createMock(WeatherForecast::class);
        $weatherForecast->expects($this->once())
            ->method('loadForecast')
            ->with(self::callback(static fn (Location $location): bool => $location->getLocationName() === 'Wolfsburg' && ! $location->hasPosition()));

        $this->createAdapter(new ActivityContext($activity, null, null, $route), $weatherForecast)
            ->guessWeatherConditions('Wolfsburg', new Account(1_700_000_000));
    }
}
