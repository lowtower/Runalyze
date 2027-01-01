<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\BestEfforts\Tests;

use App\Component\Activity\BestEffort\BestEffortType;
use App\Component\Activity\BestEffort\CriticalSpeed;
use App\Component\Activity\Value\SignedDifference;
use App\Component\Sport\InternalSport;
use App\Component\Unit\PaceUnit;
use App\Entity\Account;
use App\Entity\BestEffort;
use App\Entity\Conf;
use App\Entity\Plugin;
use App\Entity\Sport;
use App\Entity\Trackdata;
use App\Entity\Training;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Runalyze\Plugins\Statistics\BestEfforts\BestEffortStatisticsPresenter;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\InputBag;

#[Group('plugin')]
#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
final class BestEffortStatisticsPresenterTest extends AbstractFixturesAwareWebTestCase
{
    use ClockSensitiveTrait;

    private Account $account;

    private Plugin $installation;

    private Sport $running;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-06-15 12:00:00 UTC');
        $this->account = $this->getEmptyAccount();
        $this->installation = new Plugin()
            ->setAccount($this->account)
            ->setKey(BestEffortStatisticsPresenter::KEY)
            ->setType(Plugin::TYPE_STAT)
            ->setActive(Plugin::STATE_ACTIVE)
            ->setOrder(1);
        $this->getEntityManager()->persist($this->installation);
        $this->running = $this->sport(InternalSport::Running);
    }

    public function testShowsTimesWithPaceAndChange(): void
    {
        $this->addEfforts($this->running, '2025-03-01', BestEffortType::Distance, [
            400 => 90.4,
            1000 => 240.0,
            5000 => 1300.0,
        ]);
        $this->addEfforts($this->running, '2026-04-02', BestEffortType::Distance, [
            400 => 80.0,
            1000 => 241.0,
            5000 => 1300.0,
            10000 => 3600.0,
        ]);

        $this->assertSame([
            ['400 m', '1:20', '3:20', '02.04.', '1:30', '−0:10', true],
            ['1 km', '4:01', '4:01', '02.04.', '4:00', '+0:01', false],
            ['5 km', '21:40', '4:20', '02.04.', '21:40', '±0', null],
            ['10 km', '1:00:00', '6:00', '02.04.', null, null, null],
        ], $this->cells('distance'));
    }

    public function testShowsDistancesInMetersForShortDurations(): void
    {
        $this->addEfforts($this->running, '2025-03-01', BestEffortType::Duration, [
            30 => 150.0,
            300 => 1500.0,
        ]);
        $this->addEfforts($this->running, '2026-04-02', BestEffortType::Duration, [
            30 => 157.0,
            300 => 1450.0,
        ]);

        $this->assertSame([
            ['30 s', "157\u{A0}m", '3:11', '02.04.', "150\u{A0}m", '+7', true],
            ['5 min', "1,45\u{A0}km", '3:27', '02.04.', "1,50\u{A0}km", '−0,05', false],
        ], $this->cells('duration'));
    }

    public function testUsesTheUnitsOfTheAccount(): void
    {
        $this->getEntityManager()->persist(new Conf()->setAccount($this->account)->setCategory('general')->setKey('DISTANCE_UNIT_SYSTEM')->setValue('imperial'));
        $this->running->setSpeed(PaceUnit::SecondsPerMile->value);
        $this->addEfforts($this->running, '2026-04-02', BestEffortType::Duration, [
            60 => 300.0,
            3600 => 16093.44,
        ]);

        $this->assertSame([
            ['1 min', "984\u{A0}ft", '5:22', '02.04.', null, null, null],
            ['1 h', "10,00\u{A0}mi", '6:00', '02.04.', null, null, null],
        ], $this->cells('duration'));
        $this->assertSame('min/mi', $this->present()['tabs']['duration']['paceUnit']);
    }

    public function testShowsOnlyPowerForCycling(): void
    {
        $cycling = $this->sport(InternalSport::Cycling);
        $this->addEfforts($cycling, '2026-04-02', BestEffortType::Distance, [
            400 => 50.0,
        ]);
        $this->addEfforts($cycling, '2025-04-02', BestEffortType::Power, [
            1200 => 240.4,
        ]);
        $this->addEfforts($cycling, '2026-04-02', BestEffortType::Power, [
            1200 => 250.0,
        ]);

        $this->assertSame(['power'], array_keys($this->present()['tabs']));
        $this->assertSame([['20 min', "250\u{A0}W", null, '02.04.', "240\u{A0}W", '+10', true]], $this->cells('power'));
    }

    public function testStartsWithTheLatestYearWithPowerForCycling(): void
    {
        $cycling = $this->sport(InternalSport::Cycling);
        $this->addEfforts($cycling, '2024-04-02', BestEffortType::Power, [
            30 => 300.0,
        ]);
        $this->addEfforts($cycling, '2026-04-02', BestEffortType::Distance, [
            400 => 50.0,
        ]);

        $this->assertSame(2024, $this->present()['year']);
    }

    public function testOffersOnlySportsWithValues(): void
    {
        $cycling = $this->sport(InternalSport::Cycling);
        $swimming = $this->sport(InternalSport::Swimming);
        foreach ([$this->running, $cycling, $swimming] as $sport) {
            $this->addEfforts($sport, '2026-04-02', BestEffortType::Distance, [
                400 => 100.0,
            ]);
        }

        $this->assertSame([$this->running->getId()], array_keys($this->present()['sports']));
    }

    public function testShowsTheRequestedSportOrTheMainSport(): void
    {
        $cycling = $this->sport(InternalSport::Cycling);
        $this->getEntityManager()->persist(new Conf()->setAccount($this->account)->setCategory('general')->setKey('MAINSPORT')->setValue((string) $cycling->getId()));
        foreach ([$this->running, $cycling] as $sport) {
            $this->addEfforts($sport, '2026-04-02', BestEffortType::Power, [
                30 => 300.0,
            ]);
        }

        $this->assertSame($cycling->getId(), $this->present()['sport']);
        $this->assertSame($cycling->getId(), $this->present([
            'sport' => 'unknown',
        ])['sport']);
        $this->assertSame($this->running->getId(), $this->present([
            'sport' => (string) $this->running->getId(),
        ])['sport']);
    }

    public function testStartsWithTheLatestYearAndTheYearBefore(): void
    {
        $this->addTimes([
            '2022-03-01' => 90.0,
            '2024-03-01' => 80.0,
        ]);

        $data = $this->present();

        $this->assertSame(2024, $data['year']);
        $this->assertSame(2023, $data['comparison']);
        $this->assertFalse($data['tabs']['distance']['isCompared']);
    }

    #[TestWith(['2025', null, 2024])]
    #[TestWith(['2025', '2023', 2023])]
    #[TestWith(['2025', '-1', -1])]
    #[TestWith(['2025', '0', 0])]
    #[TestWith(['2025', '2025', 2024])]
    #[TestWith(['2025', 'unknown', 2024])]
    #[TestWith(['2023', null, 0])]
    #[TestWith(['-1', null, 0])]
    #[TestWith(['12', null, 0])]
    public function testComparesWithTheRequestedPeriodOrTheYearBefore(string $year, ?string $requested, int $comparison): void
    {
        $this->addTimes([
            '2023-03-01' => 90.0,
            '2024-03-01' => 85.0,
            '2025-03-01' => 80.0,
        ]);

        $data = $this->present([
            'jahr' => $year,
            'vergleich' => $requested,
        ]);

        $this->assertSame($comparison, $data['comparison']);
        $this->assertArrayNotHasKey((int) $year, $data['comparisons']);
    }

    public function testShowsTheYearOfTheDatesForAllYears(): void
    {
        $this->addTimes([
            '2023-03-01' => 80.0,
            '2024-03-01' => 85.0,
        ]);

        $this->assertSame([['400 m', '1:20', '3:20', '01.03.23', null, null, null]], $this->cells('distance', [
            'jahr' => '-1',
        ]));
    }

    public function testKeepsLengthsThatOnlyTheComparedPeriodHas(): void
    {
        $this->addEfforts($this->running, '2025-03-01', BestEffortType::Distance, [
            42195 => 14400.0,
        ]);
        $this->addEfforts($this->running, '2026-03-01', BestEffortType::Distance, [
            21097 => 6000.0,
        ]);

        $this->assertSame(['Half marathon', 'Marathon'], array_column($this->cells('distance'), 0));
        $this->assertSame([null, null, null, '4:00:00', null, null], array_slice($this->cells('distance')[1], 1));
        $chart = $this->chart('distance');
        $this->assertSame(['HM', 'M'], $chart['xAxis']['categories']);
        $this->assertSame([[[0, 284.4]], [[1, 341.27]]], array_column($chart['series'], 'data'));
    }

    public function testChartShowsFasterPacesAtTheTop(): void
    {
        $this->addTimes([
            '2025-03-01' => 90.0,
            '2026-03-01' => 80.0,
        ]);

        $chart = $this->chart('distance');

        $this->assertTrue($chart['yAxes'][0]['inverse']);
        $this->assertSame([
            'kind' => 'pace-seconds',
            'unit' => 'min/km',
        ], $chart['yAxes'][0]['formatter']);
        $this->assertSame([
            '2026' => 'chart-1',
            '2025' => 'zone-3',
        ], array_column($chart['series'], 'color', 'name'));
    }

    public function testChartShowsSpeedsIfTheSportUsesThem(): void
    {
        $this->running->setSpeed(PaceUnit::KilometerPerHour->value);
        $this->addTimes([
            '2026-03-01' => 72.0,
        ]);

        $chart = $this->chart('distance');

        $this->assertFalse($chart['yAxes'][0]['inverse']);
        $this->assertSame([[0, 20.0]], $chart['series'][0]['data']);
        $this->assertSame('20,0', $this->cells('distance')[0][2]);
    }

    public function testShowsTheCriticalSpeedWithItsChange(): void
    {
        $this->addCriticalSpeed('2025-03-01', 4.0);
        $this->addCriticalSpeed('2026-04-02', 5.0);

        $tab = $this->present()['tabs']['critical-speed'];

        $this->assertSame('3:20', $tab['figure']['value']);
        $this->assertSame('min/km', $tab['figure']['unit']);
        $this->assertEquals(new SignedDifference(true, '−0:50'), $tab['figure']['change']);
        $this->assertSame(['400 m', '800 m', '5 km'], array_column($this->cells('critical-speed'), 0));
    }

    #[TestWith([5.0, '18,0', '+3,6', true])]
    #[TestWith([3.0, '10,8', '−3,6', false])]
    public function testShowsTheCriticalSpeedInTheUnitOfTheSport(float $speed, string $value, string $change, bool $isImprovement): void
    {
        $this->running->setSpeed(PaceUnit::KilometerPerHour->value);
        $this->addCriticalSpeed('2025-03-01', 4.0);
        $this->addCriticalSpeed('2026-04-02', $speed);

        $figure = $this->present()['tabs']['critical-speed']['figure'];

        $this->assertSame($value, $figure['value']);
        $this->assertEquals(new SignedDifference($isImprovement, $change), $figure['change']);
        $this->assertFalse($this->chart('critical-speed')['yAxes'][0]['inverse']);
    }

    public function testShowsAnUnchangedCriticalSpeed(): void
    {
        $this->addCriticalSpeed('2025-03-01', 4.0);
        $this->addCriticalSpeed('2026-04-02', 4.0);

        $this->assertSame('±0', $this->present()['tabs']['critical-speed']['figure']['change']);
    }

    public function testLeavesOutTheCriticalSpeedWithoutAllOfItsDistances(): void
    {
        $this->addCriticalSpeed('2025-03-01', 4.0);
        $this->addEfforts($this->running, '2026-04-02', BestEffortType::GradeAdjusted, [
            400 => 80.0,
            5000 => 1300.0,
        ]);

        $this->assertArrayNotHasKey('critical-speed', $this->present()['tabs']);
        $this->assertNull($this->present([
            'vergleich' => '2026',
            'jahr' => '2025',
        ])['tabs']['critical-speed']['figure']['change']);
    }

    public function testChartOfTheCriticalSpeedComparesTheMonthsOfTwoYears(): void
    {
        $this->addCriticalSpeed('2024-12-01', 4.0);
        $this->addCriticalSpeed('2025-12-31', 4.0);
        $this->addCriticalSpeed('2026-04-02', 5.0);

        $chart = $this->chart('critical-speed');

        $this->assertSame(['Jan', 'Feb', 'Mar'], array_slice($chart['xAxis']['categories'], 0, 3));
        $this->assertSame(['2026', '2025'], array_column($chart['series'], 'name'));
        $none = array_fill(0, 12, null);
        $this->assertSame(array_replace($none, [250.0, 250.0, 250.0, 200.0, 200.0, 200.0]), array_column($chart['series'][0]['data'], 1));
        $this->assertSame(array_replace($none, [
            0 => 250.0,
            1 => 250.0,
            11 => 250.0,
        ]), array_column($chart['series'][1]['data'], 1));
    }

    public function testChartOfTheCriticalSpeedStartsWithTheFirstActivityForAllYears(): void
    {
        $this->addCriticalSpeed('2025-11-20', 4.0);

        $chart = $this->chart('critical-speed', [
            'jahr' => '-1',
        ]);

        $this->assertSame(['Nov 25', 'Dec 25', 'Jan 26', 'Feb 26', 'Mar 26', 'Apr 26', 'May 26', 'Jun 26'], $chart['xAxis']['categories']);
        $this->assertSame([250.0, 250.0, 250.0, 250.0, null, null, null, null], array_column($chart['series'][0]['data'], 1));
    }

    public function testChartOfTheCriticalSpeedUsesEffortsFromBeforeThePeriod(): void
    {
        $this->addCriticalSpeed('2025-12-20', 4.0);
        $this->addCriticalSpeed('2026-06-10', 5.0);

        $chart = $this->chart('critical-speed', [
            'jahr' => '6',
        ]);

        $this->assertSame('Jan 26', $chart['xAxis']['categories'][0]);
        $this->assertSame([250.0, 250.0, 250.0, null, null, 200.0], array_column($chart['series'][0]['data'], 1));
    }

    public function testRejectsTheInstallationOfAnotherAccount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->presenter()->present($this->getDefaultAccount(), $this->installation, new InputBag());
    }

    public function testRendersTheStatistics(): void
    {
        $this->addTimes([
            '2025-03-01' => 90.0,
            '2026-03-01' => 80.0,
        ]);
        $this->addEfforts($this->running, '2026-04-02', BestEffortType::Duration, [
            30 => 150.0,
        ]);

        $page = $this->requestPage();

        $this->assertSame('Best efforts', $page->filter('#statistic h1')->text());
        $this->assertCount(1, $page->filter('#statistic header a[href$="/glossary/best-efforts"]'));
        $this->assertSame('Comparison: 2025', $page->filter('[data-filter="vergleich"] summary')->text());
        $this->assertSame(['Pace per distance', 'Pace per duration'], $page->filter('#best-efforts [data-runalyze-chart-tab]')->each(static fn (Crawler $tab): string => $tab->text()));
        $this->assertCount(1, $page->filter('#best-efforts [data-runalyze-chart-panel][hidden]'));
        $table = $page->filter('#best-efforts table')->eq(0);
        $this->assertSame(['Distance', '2026', 'Pace [min/km]', 'Date', '2025', 'Difference'], $table->filter('thead th')->each(static fn (Crawler $cell): string => $cell->text()));
        $this->assertSame(['400 m', '1:20', '3:20', '01.03.', '1:30', '−0:10'], $table->filter('tbody :is(th, td)')->each(static fn (Crawler $cell): string => $cell->text()));
        $this->assertSame('−0:10', $table->filter('.text-success')->text());
        $this->assertCount(2, $table->filter('a[href*="/activity/"]'));
        $this->assertCount(0, $page->filter('[data-filter="sport"], .d-alert'));
    }

    public function testRendersTheCriticalSpeed(): void
    {
        $this->addCriticalSpeed('2025-03-01', 4.0);
        $this->addCriticalSpeed('2026-04-02', 5.0);

        $panel = $this->requestPage()->filter('[data-runalyze-chart-panel="critical-speed"]');

        $this->assertCount(1, $panel->filter('dt a[href$="/glossary/critical-speed"]'));
        $this->assertSame('3:20 min/km', $panel->filter('dl dd')->eq(0)->text());
        $this->assertSame('−0:50 compared to 2025', $panel->filter('dl dd')->eq(1)->text());
        $this->assertSame('−0:50', $panel->filter('dl .text-success')->text());
        $this->assertSame('Distance', $panel->filter('thead th')->first()->text());
    }

    public function testLinksKeepTheSelectedSportAndPeriod(): void
    {
        $this->addTimes([
            '2024-03-01' => 90.0,
            '2026-03-01' => 80.0,
        ]);

        $page = $this->requestPage('?jahr=2026&vergleich=2024');

        $this->assertSame('2024', $page->filter('[data-filter="vergleich"] [aria-current]')->text());
        $this->assertCount(1, $page->filter('[data-filter="vergleich"] a[href$="sport=' . $this->running->getId() . '&jahr=2026&vergleich=-1"]'));
        $this->assertCount(0, $page->filter('[data-filter="jahr"] a[href*="vergleich"]'));
    }

    public function testRendersAnEmptyState(): void
    {
        $page = $this->requestPage();

        $this->assertSame('No activities found.', $page->filter('.statistics-container section')->text());
        $this->assertCount(0, $page->filter('.statistics-container table, .d-alert, [data-filter]'));
    }

    public function testLinksToTheCalculationOfMissingBestEfforts(): void
    {
        $activity = $this->activity($this->running, '2026-03-01');
        $activity->setDistance(5.0);
        $this->getEntityManager()->persist(
            new Trackdata()->setActivity($activity)->setAccount($this->account)->setTime([0, 1500])->setDistance([0.0, 5.0])
        );
        $this->getEntityManager()->flush();
        $this->getEntityManager()->createQuery('DELETE ' . BestEffort::class . ' b')->execute();

        $this->assertStringEndsWith('/tools/cleanup', (string) $this->requestPage()->filter('.d-alert a')->attr('href'));
    }

    private function requestPage(string $query = ''): Crawler
    {
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $this->account, 'default');
        $page = $this->Client->request('GET', '/plugin/' . $this->installation->getId() . $query);
        $this->assertStatusCode(200, $this->Client);

        return $page;
    }

    private function presenter(): BestEffortStatisticsPresenter
    {
        return self::getContainer()->get(BestEffortStatisticsPresenter::class);
    }

    /**
     * @param array<string, string|null> $query
     * @return array<string, mixed>
     */
    private function present(array $query = []): array
    {
        $this->getEntityManager()->flush();

        return $this->presenter()->present($this->account, $this->installation, new InputBag($query));
    }

    /**
     * @param array<string, string|null> $query
     * @return array<string, mixed>
     */
    private function chart(string $type, array $query = []): array
    {
        return json_decode((string) $this->present($query)['tabs'][$type]['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, string|null> $query
     * @return array<array<int, mixed>> length, value, pace, date, compared value, change and if it is an improvement
     */
    private function cells(string $type, array $query = []): array
    {
        return array_map(static fn (array $row): array => [
            $row['label'],
            $row['effort']['text'] ?? null,
            $row['effort']['pace'] ?? null,
            $row['effort']['date'] ?? null,
            $row['compared']['text'] ?? null,
            $row['change'] instanceof SignedDifference ? $row['change']->text : $row['change'],
            $row['change'] instanceof SignedDifference ? $row['change']->isImprovement : null,
        ], $this->present($query)['tabs'][$type]['rows']);
    }

    private function sport(InternalSport $internalSport): Sport
    {
        $sport = new Sport()
            ->setAccount($this->account)
            ->setName('Sport ' . $internalSport->name)
            ->setInternalSportId($internalSport->value)
            ->setSpeed(PaceUnit::SecondsPerKilometer->value)
            ->setDistances(true);
        $this->getEntityManager()->persist($sport);
        $this->getEntityManager()->flush();

        return $sport;
    }

    /**
     * @param array<string, float> $times times for 400 m by date
     */
    private function addTimes(array $times): void
    {
        foreach ($times as $date => $time) {
            $this->addEfforts($this->running, $date, BestEffortType::Distance, [
                400 => $time,
            ]);
        }
    }

    /**
     * @param float $speed [m/s]
     */
    private function addCriticalSpeed(string $date, float $speed): void
    {
        $this->addEfforts($this->running, $date, BestEffortType::GradeAdjusted, array_map(
            static fn (int $distance): float => ($distance - 100) / $speed,
            array_combine(CriticalSpeed::DISTANCES, CriticalSpeed::DISTANCES)
        ));
    }

    /**
     * @param array<int, float> $values
     */
    private function addEfforts(Sport $sport, string $date, BestEffortType $type, array $values): void
    {
        $activity = $this->activity($sport, $date);
        foreach ($values as $length => $value) {
            $this->getEntityManager()->persist(new BestEffort($activity, $type, $length, $value, $this->account));
        }

        $this->getEntityManager()->flush();
    }

    private function activity(Sport $sport, string $date): Training
    {
        $activity = new Training()
            ->setAccount($this->account)
            ->setSport($sport)
            ->setTime(new DateTimeImmutable($date . ' 08:00:00 UTC')->getTimestamp())
            ->setS(3600);
        $this->getEntityManager()->persist($activity);
        $this->getEntityManager()->flush();

        return $activity;
    }
}
