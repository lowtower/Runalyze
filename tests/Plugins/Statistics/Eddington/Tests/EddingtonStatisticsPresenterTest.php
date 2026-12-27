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
use PHPUnit\Framework\Attributes\DataProvider;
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
        $running = $this->sport(InternalSport::Running);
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
            '2025/26' => 1,
        ], $this->valuesOf($data['overview'], $running));
    }

    public function testDrawsTheNumberOfEachSportUntilToday(): void
    {
        $running = $this->sport(InternalSport::Running);
        $cycling = $this->sport(InternalSport::Cycling);
        $this->addActivity($running, '2025-03-05 08:00:00', 5.0);
        $this->addActivity($cycling, '2025-03-01 08:00:00', 0.5);
        $this->addActivity($running, '2025-03-01 08:00:00', 5.0);
        $milliseconds = static fn (string $date): int => new DateTimeImmutable($date . ' UTC')->getTimestamp() * 1000;

        $charts = array_map(
            static fn (array $chart): array => json_decode($chart['specification'], true, flags: JSON_THROW_ON_ERROR),
            $this->present()['charts']
        );

        $this->assertSame([
            [$milliseconds('2025-03-01'), 1],
            [$milliseconds('2025-03-05'), 2],
            [$milliseconds('2025-11-15'), 2],
        ], $charts[(int) $running->getId()]['series'][0]['data']);
        $this->assertSame([
            [$milliseconds('2025-03-01'), 0],
            [$milliseconds('2025-11-15'), 0],
        ], $charts[(int) $cycling->getId()]['series'][0]['data']);
        foreach ($charts as $chart) {
            $this->assertSame($milliseconds('2025-03-01'), $chart['xAxis']['min']);
            $this->assertSame($milliseconds('2025-11-15'), $chart['xAxis']['max']);
        }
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

    public function testShowsNoSeasonsIfTheSeasonIsTheCalendarYear(): void
    {
        $running = $this->sport(InternalSport::Running);
        $this->addActivity($running, '2025-03-01 08:00:00', 5.0);
        $this->presenter()->updateConfiguration($this->account, $this->installation, [
            'season_start' => '1',
        ]);

        $data = $this->present();

        $this->assertSame([], $data['seasons']);
        $this->assertSame(['Total', 2025], array_keys($data['overview']));
    }

    #[DataProvider('provideInvalidMonths')]
    public function testKeepsTheFirstMonthOfTheSeasonForInvalidInput(mixed $month): void
    {
        $presenter = $this->presenter();
        $this->assertSame(10, $presenter->getConfigurationData($this->account, $this->installation)['seasonStart']);
        $presenter->updateConfiguration($this->account, $this->installation, [
            'season_start' => '4',
        ]);

        $presenter->updateConfiguration($this->account, $this->installation, [
            'season_start' => $month,
        ]);

        $this->assertSame(4, $presenter->getConfigurationData($this->account, $this->installation)['seasonStart']);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideInvalidMonths(): iterable
    {
        yield 'missing' => [null];
        yield 'below January' => ['0'];
        yield 'above December' => ['13'];
        yield 'text' => ['May'];
        yield 'list' => [['5']];
    }

    public function testRejectsTheInstallationOfAnotherAccount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->presenter()->present($this->getDefaultAccount(), $this->installation, new InputBag());
    }

    public function testRendersTheStatisticsAndItsConfiguration(): void
    {
        $running = $this->sport(InternalSport::Running);
        $this->addActivity($running, '2025-03-01 08:00:00', 5.0);
        $this->loginClient($this->Client, $this->account, 'default');

        $page = $this->Client->request('GET', '/my/plugin/' . $this->installation->getId());
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Eddington number', $page->filter('.panel-heading h1')->text());
        $overview = $page->filter('#eddington-overview tbody tr td');
        $this->assertStringContainsString($running->getName(), $overview->eq(0)->text());
        $this->assertSame('1 1 more day for 2', $overview->eq(1)->text());
        $this->assertSame('–', $overview->eq(3)->text());
        $this->assertSame(['2025', '1'], $page->filter('#eddington-years tbody td')->each(static fn ($cell): string => $cell->text()));
        $this->assertCount(1, $page->filter('#eddington-charts [data-runalyze-chart]'));
        $this->assertSame(['2024/25', '1'], $page->filter('#eddington-seasons tbody td')->each(static fn ($cell): string => $cell->text()));

        $configuration = $this->Client->request('GET', '/settings/plugins/config?id=' . $this->installation->getId());
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('October', $configuration->filter('#eddington-season-start option[selected]')->text());
    }

    public function testRendersAnEmptyState(): void
    {
        $this->loginClient($this->Client, $this->account, 'default');

        $page = $this->Client->request('GET', '/my/plugin/' . $this->installation->getId());

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('No activities found.', $page->filter('.statistics-container em')->text());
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
