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
use Runalyze\Plugins\Statistics\Eddington\EddingtonNumber;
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
        self::mockTime('2025-11-15 12:00:00 UTC');

        $this->account = $this->getEmptyAccount();
        $this->installation = $this->installFor($this->account);
    }

    public function testAddsUpTheActivitiesOfADay(): void
    {
        $running = $this->sport(InternalSport::Running);
        $this->addActivity($running, '2025-03-01 00:00:00', 1.2);
        $this->addActivity($running, '2025-03-01 23:59:59', 0.8);
        $this->addActivity($running, '2025-03-02 00:00:00', 2.0);

        $this->assertSame(2, $this->overview('Total', $running)?->value);
    }

    public function testSeparatesYearsAndSeasons(): void
    {
        $running = $this->sport(InternalSport::Running)->setSeasonStart(10);
        foreach (['2024-12-31 23:59:59', '2025-01-01 00:00:00', '2025-09-30 23:59:59', '2025-10-01 00:00:00'] as $time) {
            $this->addActivity($running, $time, 10.0);
        }

        $data = $this->present();

        $this->assertSame([
            2025 => 3,
            2024 => 1,
        ], $this->valuesOf($data['years'], $running));
        $this->assertSame([
            2025 => 1,
            2024 => 3,
        ], $this->valuesOf($data['seasons'], $running));
        $this->assertSame([
            'Total' => 4,
            2025 => 3,
            'Season' => 1,
        ], $this->valuesOf($data['overview'], $running));
    }

    public function testChartMarksTheLastBarThatReachesTheNeededDays(): void
    {
        $running = $this->sport(InternalSport::Running);
        foreach ([1.0, 2.0, 3.0] as $index => $distance) {
            $this->addActivity($running, sprintf('2025-03-%02d 08:00:00', $index + 1), $distance);
        }

        $chart = $this->chart($running);

        $this->assertSame(['1 km', '2 km', '3 km', '4 km'], $chart['xAxis']['categories']);
        $this->assertSame([[0, 3], [1, 2], [2, 1], [3, 0]], $chart['series'][0]['data']);
        $this->assertSame([[0, 1], [1, 2], [2, 3], [3, 4]], $chart['series'][1]['data']);
        $this->assertSame(1, $chart['series'][0]['highlightUntil']);
        $this->assertSame([[
            'x' => 1,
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

        $chart = $this->chart($running);

        $this->assertSame([0, 70], $chart['series'][0]['data'][0]);
        $this->assertSame(60, $chart['yAxes'][0]['max']);
        $this->assertSame(15, $chart['yAxes'][0]['interval']);
        $this->assertTrue($this->present()['charts'][$running->getId()]['cut']);
    }

    public function testMarkOfTheNumberStaysInsideOfTheChart(): void
    {
        $running = $this->sport(InternalSport::Running);
        for ($day = 1; $day <= 30; ++$day) {
            $this->addActivity($running, gmdate('Y-m-d H:i:s', $day * 86400), 1.0);
        }

        $chart = $this->chart($running);

        $this->assertLessThan($chart['yAxes'][0]['max'], $chart['series'][0]['annotations'][0]['y']);
    }

    public function testChartMarksNoBarWithoutANumber(): void
    {
        $running = $this->sport(InternalSport::Running);
        $this->addActivity($running, '2025-03-01 08:00:00', 0.5);

        $this->assertSame([], $this->chart($running)['series'][0]['annotations']);
    }

    public function testKeepsSportsApart(): void
    {
        $running = $this->sport(InternalSport::Running);
        $cycling = $this->sport(InternalSport::Cycling);
        $this->addActivity($running, '2025-03-01 08:00:00', 5.0);
        $this->addActivity($cycling, '2025-03-01 09:00:00', 5.0);
        $this->addActivity($cycling, '2025-03-02 09:00:00', 5.0);

        $this->assertSame(1, $this->overview('Total', $running)?->value);
        $this->assertSame(2, $this->overview('Total', $cycling)?->value);
    }

    public function testShowsOnlyStandardSportsWithDistances(): void
    {
        $running = $this->sport(InternalSport::Running);
        $custom = $this->sport(InternalSport::Generic);
        $withoutDistances = $this->sport(InternalSport::Rowing)->setDistances(false);
        $unused = $this->sport(InternalSport::Hiking);
        foreach ([$running, $custom, $withoutDistances] as $sport) {
            $this->addActivity($sport, '2025-03-01 08:00:00', 5.0);
        }

        $this->addActivity($unused, '2025-03-01 08:00:00', null);

        $this->assertSame([$running->getId()], array_keys($this->present()['sports']));
    }

    public function testIgnoresOtherAccounts(): void
    {
        $this->getEntityManager()->persist($this->getActivityForDefaultAccount(strtotime('2025-03-01 UTC'), distance: 50.0));
        $this->getEntityManager()->flush();

        $this->assertSame([], $this->present()['sports']);
    }

    public function testCountsTenMilesThatAreStoredAsRoundedKilometers(): void
    {
        $this->getEntityManager()->persist(new Conf()->setAccount($this->account)->setCategory('general')->setKey('DISTANCE_UNIT_SYSTEM')->setValue('imperial'));
        $running = $this->sport(InternalSport::Running);
        for ($day = 1; $day <= 10; ++$day) {
            $this->addActivity($running, sprintf('2025-03-%02d 08:00:00', $day), 16.09);
        }

        $this->assertSame('mi', $this->present()['unit']);
        $this->assertSame(10, $this->overview('Total', $running)?->value);
    }

    public function testEachSportHasItsOwnSeason(): void
    {
        $running = $this->sport(InternalSport::Running)->setSeasonStart(3);
        $skiing = $this->sport(InternalSport::CrossCountrySkiing)->setSeasonStart(12);
        foreach ([$running, $skiing] as $sport) {
            $this->addActivity($sport, '2025-03-01 08:00:00', 10.0);
            $this->addActivity($sport, '2025-04-01 08:00:00', 10.0);
        }

        $data = $this->present();

        $this->assertSame([2025], array_keys($this->periodsWith($data['seasons'], $running)));
        $this->assertSame([2024], array_keys($this->periodsWith($data['seasons'], $skiing)));
        $this->assertSame(['2025/26', '2024/25'], array_values($data['currentSeasonLabels']));
        $this->assertSame(2, $this->overview('Season', $running)?->value);
        $this->assertSame(2, $this->overview('Season', $skiing)?->value);
    }

    public function testShowsOnlySportsWithAnOwnSeasonInTheSeasons(): void
    {
        $running = $this->sport(InternalSport::Running)->setSeasonStart(3);
        $cycling = $this->sport(InternalSport::Cycling);
        $this->addActivity($running, '2025-04-01 08:00:00', 5.0);
        $this->addActivity($cycling, '2025-04-01 08:00:00', 5.0);

        $data = $this->present();

        $this->assertSame([$running->getId()], array_keys($data['sportsWithSeason']));
        $this->assertSame([$running->getId()], array_keys($data['overview']['Season']));
        $this->assertSame([$running->getId()], array_keys($data['seasons'][2025]));
    }

    public function testShowsNoSeasonsIfAllSeasonsAreCalendarYears(): void
    {
        $running = $this->sport(InternalSport::Running);
        $this->addActivity($running, '2025-03-01 08:00:00', 5.0);

        $data = $this->present();

        $this->assertSame([], $data['seasons']);
        $this->assertSame(['Total', 2025], array_keys($data['overview']));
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
        $overview = $page->filter('#eddington-overview tbody :is(th, td)');
        $this->assertStringContainsString($running->getName(), $overview->eq(0)->text());
        $this->assertSame('1 1 more day for 2', $overview->eq(1)->text());
        $this->assertSame('2025/26 –', $overview->eq(3)->text());
        $this->assertSame(['2025', '1'], $page->filter('#eddington-years tbody :is(th, td)')->each(static fn ($cell): string => $cell->text()));
        $this->assertCount(1, $page->filter('#eddington-charts [data-runalyze-chart]'));
        $this->assertSame(['2024/25', '1'], $page->filter('#eddington-seasons tbody :is(th, td)')->each(static fn ($cell): string => $cell->text()));
    }

    public function testExplainsWhereToChooseTheSeason(): void
    {
        $this->addActivity($this->sport(InternalSport::Running), '2025-03-01 08:00:00', 5.0);
        $this->loginClient($this->Client, $this->account, 'default');

        $page = $this->Client->request('GET', '/plugin/' . $this->installation->getId());

        $this->assertCount(0, $page->filter('#eddington-seasons'));
        $this->assertStringContainsString('first month of the season', $page->filter('#eddington-season-hint')->text());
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
     * @return array<string, mixed>
     */
    private function present(): array
    {
        $this->getEntityManager()->flush();

        return $this->presenter()->present($this->account, $this->installation, new InputBag());
    }

    /**
     * @return array<string, mixed>
     */
    private function chart(Sport $sport): array
    {
        return json_decode((string) $this->present()['charts'][$sport->getId()]['specification'], true, flags: JSON_THROW_ON_ERROR);
    }

    private function overview(string $period, Sport $sport): ?EddingtonNumber
    {
        return $this->present()['overview'][$period][$sport->getId()] ?? null;
    }

    /**
     * @param array<array<int, EddingtonNumber>> $periods
     * @return array<int>
     */
    private function valuesOf(array $periods, Sport $sport): array
    {
        return array_map(static fn (array $numbers): int => $numbers[(int) $sport->getId()]->value, $periods);
    }

    /**
     * @param array<array<int, EddingtonNumber>> $periods
     * @return array<array<int, EddingtonNumber>>
     */
    private function periodsWith(array $periods, Sport $sport): array
    {
        return array_filter($periods, static fn (array $numbers): bool => isset($numbers[(int) $sport->getId()]));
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

    private function addActivity(Sport $sport, string $time, ?float $distance): void
    {
        $this->getEntityManager()->persist(new Training()
            ->setAccount($this->account)
            ->setSport($sport)
            ->setTime(new DateTimeImmutable($time . ' UTC')->getTimestamp())
            ->setS(3600)
            ->setDistance($distance));
        $this->getEntityManager()->flush();
    }
}
