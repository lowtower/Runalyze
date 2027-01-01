<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Eddington\Tests;

use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\Conf;
use App\Entity\Plugin;
use App\Entity\Sport;
use App\Entity\Training;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Runalyze\Plugins\Statistics\Eddington\EddingtonStatisticsPresenter;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\InputBag;

#[Group('plugin')]
#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
final class EddingtonStatisticsPresenterTest extends AbstractFixturesAwareWebTestCase
{
    use ClockSensitiveTrait;

    private Account $account;

    private Plugin $installation;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-06-15 12:00:00 UTC');
        $this->account = $this->getEmptyAccount();
        $this->installation = $this->installFor($this->account);
    }

    public function testAddsUpTheActivitiesOfADay(): void
    {
        $running = $this->sport(InternalSport::Running);
        $this->addActivity($running, '2025-03-01 00:00:00', 1.2);
        $this->addActivity($running, '2025-03-01 23:59:59', 0.8);
        $this->addActivity($running, '2025-03-02 00:00:00', 2.0);

        $this->assertSame(2, $this->number('distance'));
    }

    public function testShowsDurationElevationAndTrimp(): void
    {
        $running = $this->sport(InternalSport::Running);
        $this->addActivity($running, '2025-03-01 08:00:00', 10.0, 180, 4);
        $this->addActivity($running, '2025-03-02 08:00:00', 10.0, 180, 4);
        $this->addActivity($running, '2025-03-03 08:00:00', 10.0, 179, 4);
        // The TRIMP of new activities is calculated, so fixed values need an update.
        $this->getEntityManager()->createQuery('UPDATE ' . Training::class . ' t SET t.trimp = 1 WHERE t.account = :account')
            ->execute([
                'account' => $this->account,
            ]);

        $metrics = $this->present()['metrics'];

        $this->assertSame(['distance', 'duration', 'elevation', 'trimp'], array_keys($metrics));
        $this->assertSame(['km', 'min', 'm', ''], array_column($metrics, 'unit'));
        $this->assertSame([3, 2, 3, 1], array_map(static fn (array $metric): int => $metric['number']->value, array_values($metrics)));
    }

    public function testLeavesOutMetricsWithoutValues(): void
    {
        $this->addActivity($this->sport(InternalSport::Hiking), '2025-03-01 08:00:00', null);

        $this->assertSame(['duration'], array_keys($this->present()['metrics']));
    }

    public function testSeparatesYearsAndSeasons(): void
    {
        $running = $this->sport(InternalSport::Running)->setSeasonStart(10);
        foreach (['2024-12-31 23:59:59', '2025-01-01 00:00:00', '2025-09-30 23:59:59', '2025-10-01 00:00:00'] as $time) {
            $this->addActivity($running, $time, 10.0);
        }

        $data = $this->present();

        $this->assertSame(4, $data['metrics']['distance']['number']->value);
        $this->assertSame([
            '2025' => 3,
            '2024' => 1,
        ], $this->numbersByPeriod($data['years']));
        $this->assertSame([
            '2025/26' => 1,
            '2024/25' => 3,
        ], $this->numbersByPeriod($data['seasons']));
    }

    public function testShowsTheNumbersOfTheRequestedYear(): void
    {
        $running = $this->sport(InternalSport::Running);
        $this->addDays($running, 2024, 3);
        $this->addDays($running, 2025, 2);

        $data = $this->present([
            'jahr' => 2025,
        ]);

        $this->assertSame(2025, $data['year']);
        $this->assertSame(2, $data['metrics']['distance']['number']->value);
        $this->assertStringContainsString('"highlightUntil":2', (string) $data['metrics']['distance']['chart']['specification']);
        $this->assertSame(5, $this->number('distance'));
        $this->assertSame([-1, 2025, 2024], array_keys($data['yearOptions']));
    }

    #[TestWith(['2023'])]
    #[TestWith(['unknown'])]
    #[TestWith([''])]
    public function testShowsTheTotalForAYearWithoutActivities(string $year): void
    {
        $this->addDays($this->sport(InternalSport::Running), 2025, 2);

        $this->assertSame(-1, $this->present([
            'jahr' => $year,
        ])['year']);
    }

    public function testComparesAYearWithTheYearBefore(): void
    {
        $running = $this->sport(InternalSport::Running);
        $this->addDays($running, 2021, 2);
        $this->addDays($running, 2023, 2);
        $this->addDays($running, 2024, 5);
        $this->addDays($running, 2025, 5);
        $this->addDays($running, 2026, 4);

        $changes = array_column(array_map(static fn (array $period): array => [
            'year' => $period['label'],
            'change' => $period['numbers']['distance']['change'],
        ], $this->present()['years']), 'change', 'year');

        $this->assertSame([
            2026 => '−1',
            2025 => '±0',
            2024 => '+3',
            2023 => null,
            2021 => null,
        ], $changes);
        $this->assertSame('+3', $this->present([
            'jahr' => 2024,
        ])['metrics']['distance']['change']);
    }

    public function testComparesTheTotalWithTheEndOfTheYearBefore(): void
    {
        $running = $this->sport(InternalSport::Running);
        $this->addDays($running, 2025, 3);
        $this->addDays($running, 2026, 2);

        $this->assertSame('+2', $this->present()['metrics']['distance']['change']);
    }

    public function testComparesTheTotalOfTheFirstYearWithNothing(): void
    {
        $this->addDays($this->sport(InternalSport::Running), 2026, 2);

        $this->assertNull($this->present()['metrics']['distance']['change']);
    }

    public function testChartMarksTheLastBarThatReachesTheNeededDays(): void
    {
        $running = $this->sport(InternalSport::Running);
        foreach ([1.0, 2.0, 3.0] as $index => $distance) {
            $this->addActivity($running, sprintf('2025-03-%02d 08:00:00', $index + 1), $distance);
        }

        $chart = $this->chart();

        $this->assertSame(0, $chart['xAxis']['min']);
        $this->assertSame('km', $chart['xAxis']['formatter']['unit']);
        $this->assertSame([[1, 3], [2, 2], [3, 1]], $chart['series'][0]['data']);
        $this->assertSame([[0, 0], [1, 1], [2, 2], [3, 3], [4, 4]], $chart['series'][1]['data']);
        $this->assertSame(2, $chart['series'][0]['highlightUntil']);
        $this->assertSame([[
            'x' => 2,
            'y' => 2,
            'text' => '2',
        ]], $chart['series'][0]['annotations']);
        $this->assertArrayNotHasKey('max', $chart['yAxes'][0]);
    }

    public function testChartCutsOffBarsThatAreMuchHigherThanTheNumber(): void
    {
        $running = $this->sport(InternalSport::Running);
        for ($day = 1; $day <= 70; ++$day) {
            $this->addActivity($running, gmdate('Y-m-d H:i:s', $day * 86400), $day <= 10 ? 10.0 : 1.0);
        }

        $chart = $this->chart();

        $this->assertSame([1, 70], $chart['series'][0]['data'][0]);
        $this->assertSame(60, $chart['yAxes'][0]['max']);
        $this->assertSame(15, $chart['yAxes'][0]['interval']);
        $this->assertTrue($this->present()['metrics']['distance']['chart']['cut']);
    }

    public function testMarkOfTheNumberStaysInsideOfTheChart(): void
    {
        $running = $this->sport(InternalSport::Running);
        for ($day = 1; $day <= 30; ++$day) {
            $this->addActivity($running, gmdate('Y-m-d H:i:s', $day * 86400), 1.0);
        }

        $chart = $this->chart();

        $this->assertLessThan($chart['yAxes'][0]['max'], $chart['series'][0]['annotations'][0]['y']);
    }

    public function testChartMarksNoBarWithoutANumber(): void
    {
        $running = $this->sport(InternalSport::Running);
        $this->addActivity($running, '2025-03-01 08:00:00', 0.5);

        $this->assertSame([], $this->chart()['series'][0]['annotations']);
    }

    public function testChartEndsAboveTheNumberInsteadOfTheHighestValue(): void
    {
        $this->addActivity($this->sport(InternalSport::Running), '2025-03-01 08:00:00', 10.0, 3600, 2500);

        $chart = $this->chart('elevation');

        $this->assertSame([50, 50], array_last($chart['series'][1]['data']));
    }

    public function testShowsTheRequestedSportOrTheMainSport(): void
    {
        $running = $this->sport(InternalSport::Running);
        $cycling = $this->sport(InternalSport::Cycling);
        $this->getEntityManager()->persist(new Conf()->setAccount($this->account)->setCategory('general')->setKey('MAINSPORT')->setValue((string) $cycling->getId()));
        $this->addActivity($running, '2025-03-01 08:00:00', 5.0);
        $this->addActivity($cycling, '2025-03-01 09:00:00', 5.0);
        $this->addActivity($cycling, '2025-03-02 09:00:00', 5.0);

        $this->assertSame(1, $this->number('distance', $running));
        $this->assertSame(2, $this->number('distance', $cycling));
        $this->assertSame($cycling->getId(), $this->present()['sport']);
        $this->assertSame($cycling->getId(), $this->present([
            'sport' => 'unknown',
        ])['sport']);
        $this->assertSame([$running->getName(), $cycling->getName()], array_values($this->present()['sports']));
    }

    public function testShowsOnlyStandardSportsWithDistances(): void
    {
        $running = $this->sport(InternalSport::Running);
        $custom = $this->sport(InternalSport::Generic);
        $withoutDistances = $this->sport(InternalSport::Rowing)->setDistances(false);
        $this->sport(InternalSport::Hiking);
        foreach ([$running, $custom, $withoutDistances] as $sport) {
            $this->addActivity($sport, '2025-03-01 08:00:00', 5.0);
        }

        $this->assertSame([$running->getId()], array_keys($this->present()['sports']));
    }

    public function testShowsTheSportsChosenInTheSettings(): void
    {
        $running = $this->sport(InternalSport::Running);
        $custom = $this->sport(InternalSport::Generic);
        foreach ([$running, $custom] as $sport) {
            $this->addActivity($sport, '2025-03-01 08:00:00', 5.0);
        }

        $this->presenter()->updateConfiguration($this->account, $this->installation, [
            'sport_' . $custom->getId() => '1',
        ]);
        $cycling = $this->sport(InternalSport::Cycling);

        $this->assertSame([$custom->getId()], array_keys($this->present()['sports']));
        $this->assertSame([
            $running->getName() => false,
            $custom->getName() => true,
            $cycling->getName() => true,
        ], array_column($this->presenter()->getConfigurationData($this->account, $this->installation)['sports'], 'shown', 'name'));
    }

    public function testRejectsSettingsForTheInstallationOfAnotherAccount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->presenter()->updateConfiguration($this->getDefaultAccount(), $this->installation, []);
    }

    public function testRendersTheSettings(): void
    {
        $running = $this->sport(InternalSport::Running);
        $this->sport(InternalSport::Generic);
        $this->loginClient($this->Client, $this->account, 'default');

        $page = $this->Client->request('GET', '/settings/plugins/config?id=' . $this->installation->getId());

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(2, $page->filter('fieldset input[type="checkbox"]'));
        $this->assertSame('sport_' . $running->getId(), $page->filter('fieldset input[checked]')->attr('name'));
    }

    public function testRendersOnlyTheChangeForACompletedYear(): void
    {
        $running = $this->sport(InternalSport::Running);
        $this->addDays($running, 2024, 1);
        $this->addDays($running, 2025, 3);
        $this->loginClient($this->Client, $this->account, 'default');

        $page = $this->Client->request('GET', '/plugin/' . $this->installation->getId() . '?jahr=2025');

        $this->assertSame('Distance 3 km +2 compared to 2024', $page->filter('[data-runalyze-chart-tab="distance"]')->text());
        $this->assertSame('2025', $page->filter('[data-filter="jahr"] [aria-current]')->text());
    }

    public function testColorsTheChangesLikeTheArrowsOfTheVo2max(): void
    {
        $running = $this->sport(InternalSport::Running);
        $this->addDays($running, 2022, 2);
        $this->addDays($running, 2023, 3);
        $this->addDays($running, 2024, 3);
        $this->addDays($running, 2025, 1);
        $this->loginClient($this->Client, $this->account, 'default');

        $page = $this->Client->request('GET', '/plugin/' . $this->installation->getId() . '?jahr=2025');

        $this->assertSame('−2', $page->filter('[data-runalyze-chart-tab="distance"] .text-error')->text());
        $distances = $page->filter('#eddington-years tbody td:nth-child(2)');
        $this->assertSame('−2', $distances->eq(0)->filter('.text-error')->text());
        $this->assertSame('±0', $distances->eq(1)->filter('.text-muted')->text());
        $this->assertSame('+1', $distances->eq(2)->filter('.text-success')->text());
    }

    public function testIgnoresOtherAccounts(): void
    {
        $this->getEntityManager()->persist($this->getActivityForDefaultAccount(strtotime('2025-03-01 UTC'), distance: 50.0));
        $this->getEntityManager()->flush();

        $this->assertSame([], $this->present()['sports']);
    }

    public function testUsesTheUnitsOfTheAccount(): void
    {
        $this->getEntityManager()->persist(new Conf()->setAccount($this->account)->setCategory('general')->setKey('DISTANCE_UNIT_SYSTEM')->setValue('imperial'));
        $running = $this->sport(InternalSport::Running);
        for ($day = 1; $day <= 10; ++$day) {
            // 10 miles are stored as 16.09 km, 3 m are 10 feet.
            $this->addActivity($running, sprintf('2025-03-%02d 08:00:00', $day), 16.09, 3600, 3);
        }

        $metrics = $this->present()['metrics'];

        $this->assertSame('mi', $metrics['distance']['unit']);
        $this->assertSame(10, $metrics['distance']['number']->value);
        $this->assertSame('ft', $metrics['elevation']['unit']);
        $this->assertSame(10, $metrics['elevation']['number']->value);
    }

    public function testShowsNoSeasonsIfTheSeasonIsTheCalendarYear(): void
    {
        $this->addActivity($this->sport(InternalSport::Running), '2025-03-01 08:00:00', 5.0);

        $this->assertSame([], $this->present()['seasons']);
    }

    public function testRejectsTheInstallationOfAnotherAccount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->presenter()->present($this->getDefaultAccount(), $this->installation, new InputBag());
    }

    public function testRendersTheStatistics(): void
    {
        $running = $this->sport(InternalSport::Running)->setSeasonStart(10);
        $this->addActivity($running, '2025-03-01 08:00:00', 5.0);
        $this->loginClient($this->Client, $this->account, 'default');

        $page = $this->Client->request('GET', '/plugin/' . $this->installation->getId());
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Eddington number', $page->filter('#statistic h1')->text());
        $this->assertCount(1, $page->filter('#statistic header a[href$="/glossary/eddington-number"]'));
        $this->assertSame(
            ['Distance 1 km ±0 in 2026 1 more day for 2', 'Duration 1 min ±0 in 2026 2 more days for 2'],
            $page->filter('#eddington-charts [data-runalyze-chart-tab]')->each(static fn ($tab): string => $tab->text())
        );
        $this->assertCount(2, $page->filter('#eddington-charts [data-runalyze-chart]'));
        $this->assertCount(1, $page->filter('#eddington-charts [data-runalyze-chart-panel][hidden]'));
        $this->assertSame(['2025', '1', '1'], $page->filter('#eddington-years tbody :is(th, td)')->each(static fn ($cell): string => $cell->text()));
        $this->assertSame(['2024/25', '1', '1'], $page->filter('#eddington-seasons tbody :is(th, td)')->each(static fn ($cell): string => $cell->text()));
        $this->assertCount(0, $page->filter('[data-filter="sport"]'));
    }

    public function testLinksToTheOtherSports(): void
    {
        $this->addActivity($this->sport(InternalSport::Running), '2025-03-01 08:00:00', 5.0);
        $cycling = $this->sport(InternalSport::Cycling);
        $this->addActivity($cycling, '2025-03-01 08:00:00', 5.0);
        $this->loginClient($this->Client, $this->account, 'default');

        $page = $this->Client->request('GET', '/plugin/' . $this->installation->getId());

        $this->assertCount(1, $page->filter('[data-filter="sport"] a[href*="sport=' . $cycling->getId() . '&"]'));
    }

    public function testRendersAnEmptyState(): void
    {
        $this->loginClient($this->Client, $this->account, 'default');

        $page = $this->Client->request('GET', '/plugin/' . $this->installation->getId());

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('No activities found.', $page->filter('.statistics-container section')->text());
        $this->assertCount(0, $page->filter('.statistics-container table'));
    }

    private function presenter(): EddingtonStatisticsPresenter
    {
        return self::getContainer()->get(EddingtonStatisticsPresenter::class);
    }

    /**
     * @param array<string, string|int|null> $query
     * @return array<string, mixed>
     */
    private function present(array $query = []): array
    {
        $this->getEntityManager()->flush();

        return $this->presenter()->present($this->account, $this->installation, new InputBag($query));
    }

    /**
     * @return array<string, mixed>
     */
    private function chart(string $metric = 'distance'): array
    {
        return json_decode((string) $this->present()['metrics'][$metric]['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
    }

    private function number(string $metric, ?Sport $sport = null): int
    {
        return $this->present([
            'sport' => $sport?->getId(),
        ])['metrics'][$metric]['number']->value;
    }

    /**
     * @param list<array{label: string, numbers: array<string, array{value: int, change: ?string}>}> $periods
     * @return array<int|string, int>
     */
    private function numbersByPeriod(array $periods): array
    {
        return array_map(static fn (array $numbers): int => $numbers['distance']['value'], array_column($periods, 'numbers', 'label'));
    }

    private function addDays(Sport $sport, int $year, int $count): void
    {
        for ($day = 1; $day <= $count; ++$day) {
            $this->addActivity($sport, sprintf('%d-03-%02d 08:00:00', $year, $day), 10.0);
        }
    }

    private function installFor(Account $account): Plugin
    {
        $installation = new Plugin()
            ->setAccount($account)
            ->setKey(EddingtonStatisticsPresenter::KEY)
            ->setType(Plugin::TYPE_STAT)
            ->setActive(Plugin::STATE_ACTIVE)
            ->setOrder(1);
        $this->getEntityManager()->persist($installation);
        $this->getEntityManager()->flush();

        return $installation;
    }

    private function sport(InternalSport $internalSport): Sport
    {
        $sport = new Sport()
            ->setAccount($this->account)
            ->setName('Sport ' . $internalSport->name)
            ->setInternalSportId($internalSport === InternalSport::Generic ? null : $internalSport->value)
            ->setDistances(true);
        $this->getEntityManager()->persist($sport);
        $this->getEntityManager()->flush();

        return $sport;
    }

    private function addActivity(Sport $sport, string $time, ?float $distance, int $seconds = 60, ?int $elevation = null): void
    {
        $this->getEntityManager()->persist(new Training()
            ->setAccount($this->account)
            ->setSport($sport)
            ->setTime(new DateTimeImmutable($time . ' UTC')->getTimestamp())
            ->setS($seconds)
            ->setDistance($distance)
            ->setElevation($elevation));
        $this->getEntityManager()->flush();
    }
}
