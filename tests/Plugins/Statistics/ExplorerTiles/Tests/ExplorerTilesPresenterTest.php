<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\ExplorerTiles\Tests;

use App\Component\Map\ExplorerTiles;
use App\Component\Map\ExplorerTileSize;
use App\Entity\Account;
use App\Entity\Conf;
use App\Entity\Plugin;
use App\Entity\Route;
use App\Entity\Sport;
use App\Entity\Training;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Runalyze\Plugins\Statistics\ExplorerTiles\ExplorerTilesPresenter;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\InputBag;

#[Group('plugin')]
#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
final class ExplorerTilesPresenterTest extends AbstractFixturesAwareWebTestCase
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
            ->setKey(ExplorerTilesPresenter::KEY)
            ->setType(Plugin::TYPE_STAT)
            ->setActive(Plugin::STATE_ACTIVE)
            ->setOrder(1);
        $this->getEntityManager()->persist($this->installation);
        $this->running = $this->sport('Running');
    }

    /**
     * @param list<int> $expected visited and new tiles, side of the largest square
     */
    #[TestWith([-1, '2026', [5, 2, 2]], 'all years highlight the current year')]
    #[TestWith([2026, '2026', [4, 2, 1]])]
    #[TestWith([2025, '2025', [3, 0, 1]], 'nothing stands out if all tiles are new')]
    #[TestWith([6, 'Last 6 months', [4, 2, 1]])]
    public function testCountsVisitedAndNewTilesOfThePeriod(int $period, string $label, array $expected): void
    {
        $this->addActivity($this->running, '2025-05-01', [[0, 0], [1, 0], [0, 1]]);
        $this->addActivity($this->running, '2026-02-01', [[0, 0], [1, 1]]);
        $this->addActivity($this->running, '2026-06-01', [[1, 1], [1, 0], [5, 5]]);

        $data = $this->present([
            'jahr' => (string) $period,
        ]);

        $this->assertSame($expected, [$data['count'], (int) $data['new']?->text, $data['square']]);
        $this->assertSame($label, $data['newLabel']);
    }

    public function testCanBeLimitedToOneSport(): void
    {
        $cycling = $this->sport('Cycling');
        $this->addActivity($this->running, '2026-02-01', [[0, 0], [1, 1]]);
        $this->addActivity($cycling, '2026-02-01', [[3, 3]]);

        $this->assertSame(3, $this->present()['count']);
        $this->assertSame(1, $this->present([
            'sport' => (string) $cycling->getId(),
        ])['count']);
    }

    public function testRunningStartsWithSmallTilesUntilAnotherSizeIsChosen(): void
    {
        $cycling = $this->sport('Cycling');
        $this->getEntityManager()->persist(new Conf()->setAccount($this->account)->setCategory('general')->setKey('RUNNINGSPORT')->setValue((string) $this->running->getId()));
        foreach ([$this->running, $cycling] as $sport) {
            $this->addPositions($sport, '2026-02-01', [50.0, 50.003], [8.005, 8.005]);
        }

        $this->assertSame([14, 1], $this->sizeAndCount([]));
        $this->assertSame([17, 2], $this->sizeAndCount([
            'size' => '17',
        ]));
        $this->assertSame([17, 2], $this->sizeAndCount([
            'sport' => (string) $this->running->getId(),
        ]));
        $this->assertSame([14, 1], $this->sizeAndCount([
            'sport' => (string) $this->running->getId(),
            'size' => '14',
        ]));
        $this->assertSame([14, 1], $this->sizeAndCount([
            'sport' => (string) $cycling->getId(),
            'size' => '15',
        ]));
    }

    public function testSizeIsKeptForAnotherPeriodButNotForAnotherSport(): void
    {
        $page = $this->requestPage('?size=17');

        $this->assertSame('Small tiles', $page->filter('[data-filter="size"] [aria-current]')->text());
        $this->assertStringContainsString('size=17', (string) $page->filter('[data-filter="jahr"] a')->first()->attr('href'));
        $this->assertStringNotContainsString('size=', (string) $page->filter('[data-filter="sport"] a')->last()->attr('href'));
    }

    public function testMapDistinguishesKnownNewAndConnectedTilesAndTheLargestSquare(): void
    {
        $this->addActivity($this->running, '2025-05-01', [[0, 0], [1, 0], [0, 1], [1, 1], [2, 1]]);
        $this->addActivity($this->running, '2026-02-01', [[1, 2], [5, 5]]);

        $data = $this->present();

        $this->assertSame([1, 2, 3, 4], array_column($data['layers'], 'id'));
        $this->assertSame([4, 1, 2, 1], array_map(static fn (array $layer): int => count($layer['segments']), $data['layers']));
        [$south, $west, $north, $east] = new ExplorerTiles([], ExplorerTileSize::Large)->bounds($this->tile(0, 0), 2);
        $this->assertSame([[$north, $west], [$north, $east], [$south, $east], [$south, $west], [$north, $west]], $data['layers'][3]['segments'][0]);
        $this->assertLessThan($south, $data['bounds'][0]);
        $this->assertGreaterThan($east, $data['bounds'][3]);
    }

    /**
     * @param array<string, array{int, int}> $expected tiles visited before and new tiles
     */
    #[TestWith([-1, [
        '2024' => [0, 2],
        '2025' => [2, 0],
        '2026' => [2, 3],
    ]], 'all years')]
    #[TestWith([2026, [
        'Jan' => [2, 0],
        'Feb' => [2, 1],
        'Mar' => [3, 0],
        'Apr' => [3, 0],
        'May' => [3, 0],
        'Jun' => [3, 2],
    ]], 'current year until today')]
    #[TestWith([12, [
        'Jul 25' => [2, 0],
        'Aug 25' => [2, 0],
        'Sep 25' => [2, 0],
        'Oct 25' => [2, 0],
        'Nov 25' => [2, 0],
        'Dec 25' => [2, 0],
        'Jan 26' => [2, 0],
        'Feb 26' => [2, 1],
        'Mar 26' => [3, 0],
        'Apr 26' => [3, 0],
        'May 26' => [3, 0],
        'Jun 26' => [3, 2],
    ]], 'rolling year includes the month and year')]
    public function testChartShowsTheGrowthOverTime(int $period, array $expected): void
    {
        $this->addActivity($this->running, '2024-05-01', [[0, 0], [1, 0]]);
        $this->addActivity($this->running, '2026-02-01', [[0, 0], [1, 1]]);
        $this->addActivity($this->running, '2026-06-01', [[1, 1], [5, 5], [5, 6]]);

        $chart = json_decode((string) $this->present([
            'jahr' => (string) $period,
        ])['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $growth = [];
        foreach ($chart['xAxis']['categories'] as $index => $label) {
            $growth[$label] = array_map(static fn (array $series): int => $series['data'][$index][1], $chart['series']);
        }

        $this->assertSame(['Visited before', 'New tiles'], array_column($chart['series'], 'name'));
        $this->assertSame($expected, $growth);
    }

    public function testPageShowsFiguresAndMap(): void
    {
        $this->addActivity($this->running, '2026-02-01', [[1, 0], [0, 1], [1, 1], [2, 1], [1, 2]]);

        $page = $this->requestPage();

        $this->assertSame(['5', '1×1', '1'], $page->filter('#explorer-tiles dd')->each(static fn (Crawler $value): string => $value->text()));
        $this->assertSame(['Visited before', 'Largest cluster', "Largest square (1,6 × 1,6\u{a0}km)"], $page->filter('#explorer-tiles li')->each(static fn (Crawler $entry): string => $entry->text()));
        $this->assertCount(1, $page->filter('#map-explorer-tiles[data-runalyze-map]'));
        $this->assertCount(0, $page->filter('.d-alert'));
    }

    public function testPageWithoutRoutesShowsNoMap(): void
    {
        $page = $this->requestPage();

        $this->assertStringContainsString('No activities found.', $page->text());
        $this->assertCount(0, $page->filter('#explorer-tiles'));
    }

    public function testPageLinksToTheCalculationOfMissingTiles(): void
    {
        $this->addActivity($this->running, '2026-02-01', [[0, 0]]);
        $this->getEntityManager()->getConnection()->executeStatement('UPDATE runalyze_route SET tiles = NULL');

        $this->assertCount(1, $this->requestPage()->filter('.d-alert a[href$="/tools/cleanup"]'));
    }

    /**
     * @param array<string, string> $query
     * @return array<string, mixed>
     */
    private function present(array $query = []): array
    {
        $this->getEntityManager()->flush();

        return self::getContainer()->get(ExplorerTilesPresenter::class)->present($this->account, $this->installation, new InputBag($query));
    }

    /**
     * @param array<string, string> $query
     * @return array{int, int}
     */
    private function sizeAndCount(array $query): array
    {
        $data = $this->present($query);

        return [$data['size'], $data['count']];
    }

    private function requestPage(string $query = ''): Crawler
    {
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $this->account, 'default');
        $page = $this->Client->request('GET', '/plugin/' . $this->installation->getId() . $query);
        $this->assertStatusCode(200, $this->Client);

        return $page;
    }

    private function sport(string $name): Sport
    {
        $sport = new Sport()->setAccount($this->account)->setName($name);
        $this->getEntityManager()->persist($sport);
        $this->getEntityManager()->flush();

        return $sport;
    }

    /**
     * @param list<array{int, int}> $tiles column and row
     */
    private function addActivity(Sport $sport, string $date, array $tiles): void
    {
        $latitudes = [];
        $longitudes = [];
        foreach ($tiles as [$column, $row]) {
            [$south, $west, $north, $east] = new ExplorerTiles([], ExplorerTileSize::Large)->bounds($this->tile($column, $row));
            $latitudes[] = ($south + $north) / 2;
            $longitudes[] = ($west + $east) / 2;
        }

        $this->addPositions($sport, $date, $latitudes, $longitudes);
    }

    /**
     * @param list<float> $latitudes
     * @param list<float> $longitudes
     */
    private function addPositions(Sport $sport, string $date, array $latitudes, array $longitudes): void
    {
        $route = new Route()->setAccount($this->account)->setLatitudesAndLongitudes($latitudes, $longitudes);
        $this->getEntityManager()->persist($route);
        $this->getEntityManager()->persist(
            new Training()
                ->setAccount($this->account)
                ->setSport($sport)
                ->setRoute($route)
                ->setTime(new DateTimeImmutable($date . ' 08:00:00 UTC')->getTimestamp())
                ->setS(3600)
        );
        $this->getEntityManager()->flush();
    }

    private function tile(int $column, int $row): int
    {
        return ExplorerTileSize::Large->containing(ExplorerTiles::visitedBy([50.0], [8.0])[0]) + $column * ExplorerTiles::ROWS + $row;
    }
}
