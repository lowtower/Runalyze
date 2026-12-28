<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Component\Configuration\Parameter\WeekStart;
use App\Component\Date\LocalTime;
use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\Plugin;
use App\Entity\PluginConf;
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

    private function setWeeklyGoal(string $goal, int $state = Plugin::STATE_ACTIVE): void
    {
        $panel = $this->findPluginOf($this->account, 'RunalyzePluginPanel_Ziele')
            ->setActive($state);
        $this->getEntityManager()
            ->persist(new PluginConf()->setPlugin($panel)->setConfig('ziel_woche')->setValue($goal));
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
        $this->setWeeklyGoal('40');
        $this->addActivity($this->running, '2020-03-01', 'Sunday before', 9.0);
        $first = $this->addActivity($this->running, '2020-03-02', 'Monday run', 10.0);
        $last = $this->addActivity($this->running, '2020-03-08', 'Sunday run', 12.0);
        $this->addActivity($this->getDefaultAccountsRunningSport(), '2020-03-04', 'Foreign run', 11.0);

        $week = $this->requestWeek('2020-03-05');

        $this->assertSame('Week 10', $week->filter('h1')->text());
        $this->assertStringContainsString('55% of your weekly goal of 40', $week->text());
        $this->assertSame('55% of the weekly goal', $week->filter('svg[role="img"]')->attr('aria-label'));
        $this->assertSame([(string) $first, (string) $last], $week->filter('ol a.training')->extract(['rel']));
        $this->assertCount(7, $week->filter('ol > li'));
        $this->assertStringNotContainsString('Foreign run', $week->text());
        $this->assertSame(
            '/dashboard/week?start=' . strtotime('2020-03-02 UTC') . '&end=' . strtotime('2020-03-08 23:59:59 UTC'),
            $week->filter('#refreshDataBrowser')->attr('href')
        );
    }

    public function testAReachedGoalIsNamed(): void
    {
        $this->setWeeklyGoal('40');
        $this->addActivity($this->running, '2020-03-02', 'Ultra', 50.0);

        $this->assertStringContainsString('reached (125%)', $this->requestWeek('2020-03-05')->text());
    }

    public function testOtherSportsDoNotCountTowardsTheGoal(): void
    {
        $this->setWeeklyGoal('40');
        $this->addActivity($this->running, '2020-03-02', 'Run', 10.0);
        $this->addActivity($this->findSportOf($this->account, InternalSport::Cycling), '2020-03-03', 'Ride', 60.0);

        $week = $this->requestWeek('2020-03-05');

        $this->assertStringContainsString('25% of your weekly goal', $week->text());
        $this->assertStringContainsString('All sports: 2x, 2:00:00', $week->text());
    }

    #[TestWith(['0', Plugin::STATE_ACTIVE])]
    #[TestWith(['invalid', Plugin::STATE_ACTIVE])]
    #[TestWith(['40', Plugin::STATE_INACTIVE])]
    public function testTheMainSportIsShownWithoutAGoal(string $goal, int $state): void
    {
        $cycling = $this->findSportOf($this->account, InternalSport::Cycling);
        self::getContainer()->get(ConfRepository::class)->updateOrInsert($this->account, 'general', 'MAINSPORT', (string) $this->idOf($cycling));
        $this->setWeeklyGoal($goal, $state);
        $this->addActivity($cycling, '2020-03-02', 'Ride', 60.0);

        $summary = $this->requestWeek('2020-03-05')->filter('section')->first();

        $this->assertCount(0, $summary->filter('svg[role="img"]'));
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

        $previous = $page->filter('#data-browser header a.ajax[target="data-browser-inner"]')->first();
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
}
