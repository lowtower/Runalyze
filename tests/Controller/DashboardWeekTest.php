<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Component\Configuration\Parameter\WeekStart;
use App\Component\Date\LocalTime;
use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\Plugin;
use App\Entity\PluginConf;
use App\Entity\Route;
use App\Entity\Sport;
use App\Entity\Training;
use App\Repository\ConfRepository;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DomCrawler\Crawler;

#[Group('requiresKernel')]
#[Group('requiresClient')]
final class DashboardWeekTest extends AbstractFixturesAwareWebTestCase
{
    private Account $account;

    private Sport $running;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = $this->registerUniqueAccount();
        $this->running = $this->findSportOf($this->account, InternalSport::Running);
    }

    private function addActivity(Sport $sport, string $date, string $title, ?float $distance = null): int
    {
        $activity = new Training()
            ->setAccount($sport->getAccount())
            ->setSport($sport)
            ->setTime(LocalTime::fromString($date . ' 12:00')->getTimestamp())
            ->setS(3600)
            ->setDistance($distance)
            ->setTitle($title);
        $this->getEntityManager()
            ->persist($activity);
        $this->getEntityManager()
            ->flush();

        return $this->idOf($activity);
    }

    /**
     * @param non-empty-list<string> $geohashes
     */
    private function addRoute(int $activityId, array $geohashes): void
    {
        $route = new Route()
            ->setAccount($this->account)
            ->setName('')
            ->setGeohashes($geohashes);
        $this->getEntityManager()
            ->persist($route);
        $this->getEntityManager()
            ->find(Training::class, $activityId)
            ?->setRoute($route);
        $this->getEntityManager()
            ->flush();
    }

    private function setGoal(string $key, string $goal, int $state = Plugin::STATE_ACTIVE): void
    {
        $panel = $this->findPluginOf($this->account, 'RunalyzePluginPanel_Ziele')
            ->setActive($state);
        $this->getEntityManager()
            ->persist(new PluginConf()->setPlugin($panel)->setConfig($key)->setValue($goal));
        $this->getEntityManager()
            ->flush();
    }

    private function requestWeek(string $day): Crawler
    {
        $this->loginClient($this->Client, $this->account, 'default');
        $page = $this->Client->request('GET', '/dashboard?start=' . strtotime($day . ' UTC'));
        $this->assertStatusCode(200, $this->Client);

        return $page->filter('#data-browser');
    }

    public function testTheWeekShowsTheProgressTowardsTheGoal(): void
    {
        $this->setGoal('ziel_woche', '40');
        $this->addActivity($this->running, '2020-03-01', 'Sunday before', 9.0);
        $first = $this->addActivity($this->running, '2020-03-02', 'Monday run', 10.0);
        $last = $this->addActivity($this->running, '2020-03-08', 'Sunday run', 12.0);
        $this->addActivity($this->getDefaultAccountsRunningSport(), '2020-03-04', 'Foreign run', 11.0);

        $week = $this->requestWeek('2020-03-05');

        $this->assertSame('Week 10', $week->filter('h1')->text());
        $this->assertStringContainsString('55% of your weekly goal of 40', $week->text());
        $this->assertSame('55% of the weekly goal', $week->filter('progress')->attr('aria-label'));
        $this->assertSame([(string) $first, (string) $last], $week->filter('ol a.training')->extract(['rel']));
        $this->assertCount(7, $week->filter('ol')->first()->filter('li'));
        $this->assertStringNotContainsString('Foreign run', $week->text());
        $this->assertSame(
            '/dashboard/week?start=' . strtotime('2020-03-02 UTC') . '&end=' . strtotime('2020-03-08 23:59:59 UTC'),
            $week->filter('#refreshDataBrowser')->attr('href')
        );
    }

    public function testEachActivityOfADayHasItsOwnLinkWithSportDistanceAndDuration(): void
    {
        $cycling = $this->findSportOf($this->account, InternalSport::Cycling);
        $run = $this->addActivity($this->running, '2020-03-02', 'Morning run', 10.0);
        $ride = $this->addActivity($cycling, '2020-03-02', 'Evening ride', 30.0);

        $links = $this->requestWeek('2020-03-05')->filter('ol')->first()->filter('li')->first()->filter('a');

        $this->assertSame(['/activity/' . $run, '/activity/' . $ride], $links->extract(['href']));
        $this->assertCount(1, $links->first()->filter('i.' . $this->running->getImg()));
        $this->assertCount(1, $links->last()->filter('i.' . $cycling->getImg()));
        $this->assertStringContainsString('10.0 km 1:00:00 6:00', $links->first()->text());
        $this->assertStringContainsString('30.0 km 1:00:00', $links->last()->text());
    }

    #[TestWith([10.0, '25%', 'start'])]
    #[TestWith([11.9, '29%', 'start'])]
    #[TestWith([12.0, '30%', 'end'])]
    #[TestWith([50.0, '100%', 'end'])]
    public function testTheReachedDistanceIsAtTheEndOfTheBar(float $distance, string $position, string $anchor): void
    {
        $this->setGoal('ziel_woche', '40');
        $this->addActivity($this->running, '2020-03-02', 'Run', $distance);

        $label = $this->requestWeek('2020-03-05')->filter('progress + svg text');

        $this->assertSame([$position, $anchor], [$label->attr('x'), $label->attr('text-anchor')]);
        $this->assertSame(number_format($distance, 1) . "\u{00a0}km", $label->text());
    }

    /**
     * @param non-empty-list<string> $secondRoute
     * @param list<int> $pathsPerSketch
     */
    #[TestWith([['u33dc1000000', 'u33dc8000000'], [2], 2])]
    #[TestWith([['rchcw0000000', 'rchcx0000000'], [1, 1], 0])]
    public function testRoutesOfADayShareASketchInTheSameArea(array $secondRoute, array $pathsPerSketch, int $colorMarks): void
    {
        $this->addRoute($this->addActivity($this->running, '2020-03-02', 'Morning run', 10.0), ['u33dc0000000', 'u33dcb000000']);
        $this->addRoute($this->addActivity($this->running, '2020-03-02', 'Evening run', 5.0), $secondRoute);

        $day = $this->requestWeek('2020-03-05')->filter('ol')->first()->filter('li')->first();

        $this->assertSame($pathsPerSketch, $day->filter('svg')->each(static fn (Crawler $sketch): int => $sketch->filter('path')->count()));
        $this->assertCount(2, $day->filter('a'));
        $this->assertCount($colorMarks, $day->filter('a span.bg-current'));
    }

    public function testAReachedGoalIsNamed(): void
    {
        $this->setGoal('ziel_woche', '40');
        $this->addActivity($this->running, '2020-03-02', 'Ultra', 50.0);

        $this->assertStringContainsString('reached (125%)', $this->requestWeek('2020-03-05')->text());
    }

    public function testOtherSportsDoNotCountTowardsTheGoal(): void
    {
        $this->setGoal('ziel_woche', '40');
        $this->addActivity($this->running, '2020-03-02', 'Run', 10.0);
        $this->addActivity($this->findSportOf($this->account, InternalSport::Cycling), '2020-03-03', 'Ride', 60.0);

        $week = $this->requestWeek('2020-03-05');

        $this->assertStringContainsString('25% of your weekly goal', $week->text());
        $this->assertSame('70.0 km', str_replace("\u{00a0}", ' ', $week->filter('section p')->first()->text()));
        $this->assertCount(2, $week->filter('section table')->first()->filter('tbody tr'));
        $this->assertStringContainsString('Latest activity, Tue, Mar 3', $week->filter('section')->first()->text());
    }

    #[TestWith(['0', Plugin::STATE_ACTIVE])]
    #[TestWith(['invalid', Plugin::STATE_ACTIVE])]
    #[TestWith(['40', Plugin::STATE_INACTIVE])]
    public function testTheMainSportIsShownWithoutAGoal(string $goal, int $state): void
    {
        $cycling = $this->findSportOf($this->account, InternalSport::Cycling);
        self::getContainer()->get(ConfRepository::class)->updateOrInsert($this->account, 'general', 'MAINSPORT', (string) $this->idOf($cycling));
        $this->setGoal('ziel_woche', $goal, $state);
        $this->addActivity($cycling, '2020-03-02', 'Ride', 60.0);

        $summary = $this->requestWeek('2020-03-05')->filter('section')->first();

        $this->assertCount(0, $summary->filter('progress'));
        $this->assertStringStartsWith('60.0', $summary->text());
        $this->assertStringContainsString($cycling->getName(), $summary->text());
    }

    public function testTheWeekStartsOnTheConfiguredDay(): void
    {
        self::getContainer()->get(ConfRepository::class)->updateOrInsert($this->account, 'general', 'WEEK_START', (string) WeekStart::SUNDAY);

        $week = $this->requestWeek('2020-03-08');

        $this->assertStringContainsString('start=' . strtotime('2020-03-08 UTC') . '&', (string) $week->filter('#refreshDataBrowser')->attr('href'));
        $this->assertStringContainsString('Sunday, March 8', $week->filter('ol > li')->first()->text());
    }

    public function testOnlyTheWeekIsLoadedForTheNeighborWeeks(): void
    {
        $this->loginClient($this->Client, $this->account, 'default');
        $page = $this->Client->request('GET', '/dashboard');
        $this->assertSame('This week', $page->filter('#data-browser h1')->text());

        $previous = $page->filter('#data-browser header a.ajax[data-target="data-browser-inner"]')->first();
        $week = $this->Client->xmlHttpRequest('GET', (string) $previous->attr('href'));

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringStartsWith('Week ', $week->filter('h1')->text());
        $this->assertCount(0, $week->filter('#container, #panels'));
        $this->assertCount(1, $week->filter('a[href="/dashboard/week"]'));
    }

    public function testTheLatestActivitiesAreIndependentOfTheWeek(): void
    {
        $ids = array_map(
            fn (int $day): int => $this->addActivity($this->running, '2036-01-0' . $day, 'Run ' . $day),
            range(1, 6)
        );

        $rows = $this->requestWeek('2020-03-05')->filter('tr.training');

        $this->assertSame(
            array_map(static fn (int $id): string => 'training_' . $id, array_reverse(array_slice($ids, 1))),
            $rows->extract(['id'])
        );
    }

    #[TestWith([PHP_INT_MAX])]
    #[TestWith([PHP_INT_MIN])]
    #[TestWith([-1])]
    public function testATimeOutsideOfTheCalendarDoesNotBreakTheOverview(int $start): void
    {
        $this->loginClient($this->Client, $this->account, 'default');
        $this->Client->request('GET', '/dashboard/week?start=' . $start);

        $this->assertStatusCode(200, $this->Client);
    }

    public function testTheMonthsAreComparedWithTheGoal(): void
    {
        $this->setGoal('ziel_mon', '100');
        $this->addActivity($this->running, '2019-03-31', 'Before the first month', 50.0);
        $this->addActivity($this->running, '2020-02-29', 'Leap day', 60.0);
        $this->addActivity($this->running, '2020-02-01', 'First of February', 50.0);
        $this->addActivity($this->running, '2020-03-31', 'Last of March', 30.0);
        $this->addActivity($this->findSportOf($this->account, InternalSport::Cycling), '2020-03-10', 'Ride', 70.0);
        $this->addActivity($this->getDefaultAccountsRunningSport(), '2020-03-10', 'Foreign run', 70.0);

        $month = $this->requestWeek('2020-03-05')->filter('section')->eq(1);

        $this->assertSame('March 2020', $month->filter('h2')->text());
        $this->assertStringContainsString("30.0\u{00a0}km of 100\u{00a0}km", $month->text());
        $this->assertCount(12, $month->filter('li a'));
        $this->assertStringContainsString('April 2019: 0', $month->filter('li a')->first()->text());
        $this->assertStringContainsString('February 2020: 110', $month->filter('li a')->eq(10)->text());
        $this->assertStringContainsString('March 2020: 30', $month->filter('li a')->last()->text());
        $this->assertSame(
            '/calendar?start=' . strtotime('2020-02-01 UTC') . '&end=' . strtotime('2020-02-29 23:59:59 UTC'),
            $month->filter('li a')->eq(10)->attr('href')
        );
        $this->assertStringNotContainsString('per day', $month->text());
    }

    public function testTheMonthsShowTheMainSportWithoutAGoal(): void
    {
        $cycling = $this->findSportOf($this->account, InternalSport::Cycling);
        self::getContainer()->get(ConfRepository::class)->updateOrInsert($this->account, 'general', 'MAINSPORT', (string) $this->idOf($cycling));
        $this->addActivity($cycling, '2020-03-10', 'Ride', 70.0);

        $month = $this->requestWeek('2020-03-05')->filter('section')->eq(1);

        $this->assertStringContainsString($cycling->getName() . ', 70.0', $month->text());
        $this->assertCount(0, $month->filter('line'));
    }

    public function testTheOverviewHasNoStatistics(): void
    {
        $this->loginClient($this->Client, $this->account, 'default');
        $overview = $this->Client->request('GET', '/dashboard');

        $this->assertCount(0, $overview->filter('#statistics-nav a[aria-current=page]'));
        $this->assertCount(1, $overview->filter('#statistics-inner > em'));
    }
}
