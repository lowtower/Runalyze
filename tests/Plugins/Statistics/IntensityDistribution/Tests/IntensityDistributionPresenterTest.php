<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\IntensityDistribution\Tests;

use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\HeartRateDistribution;
use App\Entity\Plugin;
use App\Entity\Sport;
use App\Entity\Trackdata;
use App\Entity\Training;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Plugins\Statistics\IntensityDistribution\IntensityDistributionPresenter;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\InputBag;

#[Group('plugin')]
#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
final class IntensityDistributionPresenterTest extends AbstractFixturesAwareWebTestCase
{
    use ClockSensitiveTrait;

    private const array POLARIZED_HOUR = [
        120 => 2880,
        150 => 180,
        170 => 540,
    ];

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
            ->setKey(IntensityDistributionPresenter::KEY)
            ->setType(Plugin::TYPE_STAT)
            ->setActive(Plugin::STATE_ACTIVE)
            ->setOrder(1);
        $this->getEntityManager()->persist($this->installation);
        $this->running = $this->sport('Running')->setFirstThreshold(142)->setSecondThreshold(163);
    }

    public function testSumsTheTimeInTheZonesOfThePeriod(): void
    {
        $this->addActivity($this->running, '2025-12-31', [
            170 => 9999,
        ]);
        $this->addActivity($this->running, '2026-01-01', self::POLARIZED_HOUR);
        $this->addActivity($this->running, '2026-06-15', self::POLARIZED_HOUR);

        $data = $this->present();

        $this->assertSame('2,38', $data['index']);
        $this->assertSame([
            ['Zone 1, easy', '1:36', '< 142 bpm', 80.0],
            ['Zone 2, moderate', '0:06', '142–162 bpm', 5.0],
            ['Zone 3, hard', '0:18', '≥ 163 bpm', 15.0],
        ], array_map(static fn (array $zone): array => [$zone['label'], $zone['time'], $zone['limits'], $zone['share']], $data['zones']));
    }

    public function testShowsOneBarPerMonthOfAYear(): void
    {
        $this->addActivity($this->running, '2026-02-28', self::POLARIZED_HOUR);
        $this->addActivity($this->running, '2026-02-01', self::POLARIZED_HOUR);

        $bars = $this->bars();

        $this->assertCount(12, $bars);
        $this->assertSame(['Jan', [0.0, 0.0, 0.0]], $bars[0]);
        $this->assertSame(['Feb', [1.6, 0.1, 0.3]], $bars[1]);
    }

    public function testShowsOneBarPerWeekForSixMonths(): void
    {
        $this->addActivity($this->running, '2026-06-07', self::POLARIZED_HOUR);
        $this->addActivity($this->running, '2026-06-08', self::POLARIZED_HOUR);
        $this->addActivity($this->running, '2026-06-14', self::POLARIZED_HOUR);

        $bars = $this->bars('6');

        $this->assertSame('29.12.', $bars[0][0]);
        $this->assertSame([
            ['01.06.', [0.8, 0.05, 0.15]],
            ['08.06.', [1.6, 0.1, 0.3]],
            ['15.06.', [0.0, 0.0, 0.0]],
        ], array_slice($bars, -3));
    }

    public function testShowsOneBarPerMonthForTwelveMonths(): void
    {
        $this->addActivity($this->running, '2026-06-01', self::POLARIZED_HOUR);

        $bars = $this->bars('12');

        $this->assertCount(12, $bars);
        $this->assertSame('Jul 25', $bars[0][0]);
        $this->assertSame(['Jun 26', [0.8, 0.05, 0.15]], $bars[11]);
    }

    public function testShowsOneBarPerYearForAllYears(): void
    {
        $this->addActivity($this->running, '2024-05-01', self::POLARIZED_HOUR);
        $this->addActivity($this->running, '2026-05-01', self::POLARIZED_HOUR);

        $this->assertSame([
            ['2024', [0.8, 0.05, 0.15]],
            ['2025', [0.0, 0.0, 0.0]],
            ['2026', [0.8, 0.05, 0.15]],
        ], $this->bars('-1'));
    }

    public function testOffersSportsWithHeartRateAndStartsWithTheLatestYear(): void
    {
        $cycling = $this->sport('Cycling');
        $this->sport('Swimming');
        $this->addActivity($this->running, '2026-05-01', self::POLARIZED_HOUR);
        $this->addActivity($cycling, '2024-05-01', self::POLARIZED_HOUR);

        $data = $this->present([
            'sport' => (string) $cycling->getId(),
        ]);

        $this->assertEqualsCanonicalizing(['Running', 'Cycling'], array_values($data['sports']));
        $this->assertSame([$cycling->getId(), 2024], [$data['sport'], $data['year']]);
    }

    public function testPageLinksToTheSettingsWithoutThresholds(): void
    {
        $cycling = $this->sport('Cycling')->setInternalSportId(InternalSport::Cycling->value);
        $this->addActivity($cycling, '2026-05-01', self::POLARIZED_HOUR)->setFitLactateThresholdHR(165);

        $page = $this->requestPage();

        $this->assertCount(1, $page->filter('a[href$="/settings/sport/' . $cycling->getId() . '/edit"]'));
        $this->assertStringContainsString('at 165 bpm', $page->filter('.d-alert')->text());
        $this->assertStringContainsString('146 and 178 bpm', $page->filter('.d-alert')->text());
        $this->assertCount(0, $page->filter('#intensity-distribution'));
    }

    public function testPageShowsZonesAndChart(): void
    {
        $this->addActivity($this->running, '2026-05-01', self::POLARIZED_HOUR);

        $page = $this->requestPage();

        $this->assertSame(['2,38', '0:48 h', '0:03 h', '0:09 h'], $page->filter('#intensity-distribution dd:nth-of-type(1)')->each(static fn (Crawler $value): string => $value->text()));
        $this->assertSame(['0%', '80%', '85%'], $page->filter('#intensity-distribution > svg rect')->each(static fn (Crawler $bar): string => (string) $bar->attr('x')));
        $this->assertCount(0, $page->filter('.d-alert'));
    }

    public function testPageWithoutTimeInThePeriodShowsNoFigures(): void
    {
        $this->addActivity($this->running, '2026-05-01', self::POLARIZED_HOUR);

        $this->assertStringContainsString('No activities found.', $this->requestPage('?jahr=2025')->text());
    }

    public function testPageLinksToTheCalculationOfMissingDistributions(): void
    {
        $activity = $this->activity($this->running, '2026-05-01');
        $this->getEntityManager()->persist(new Trackdata()->setActivity($activity)->setAccount($this->account)->setTime([0, 10])->setHeartrate([120, 130]));
        $this->getEntityManager()->flush();
        $this->getEntityManager()->getConnection()->executeStatement('DELETE FROM runalyze_heart_rate_distribution');

        $page = $this->requestPage();

        $this->assertCount(1, $page->filter('.d-alert a[href$="/tools/cleanup"]'));
        $this->assertStringContainsString('No activities found.', $page->text());
    }

    /**
     * @param array<string, string> $query
     * @return array<string, mixed>
     */
    private function present(array $query = []): array
    {
        $this->getEntityManager()->flush();

        return self::getContainer()->get(IntensityDistributionPresenter::class)->present($this->account, $this->installation, new InputBag($query));
    }

    /**
     * @return list<array{string, list<float>}> label and hours per zone
     */
    private function bars(?string $period = null): array
    {
        $chart = json_decode((string) $this->present(array_filter([
            'jahr' => $period,
        ]))['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);

        $bars = [];
        foreach (array_values($chart['xAxis']['categories']) as $index => $label) {
            $bars[] = [(string) $label, array_map(static fn (array $series): float => (float) $series['data'][$index][1], array_values($chart['series']))];
        }

        return $bars;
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
     * @param array<int, int> $seconds by heart rate
     */
    private function addActivity(Sport $sport, string $date, array $seconds): Training
    {
        $activity = $this->activity($sport, $date);
        $this->getEntityManager()->persist(new HeartRateDistribution($activity, $seconds, $this->account));
        $this->getEntityManager()->flush();

        return $activity;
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
