<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Repository\TrackdataRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class ViewControllerTrackdataTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->registerUniqueAccount();
    }

    private function getTrainingRepository(): TrainingRepository
    {
        return $this->getEntityManager()
            ->getRepository(Training::class);
    }

    private function getTrackdataRepository(): TrackdataRepository
    {
        return $this->getEntityManager()
            ->getRepository(Trackdata::class);
    }

    private function createTrainingForAccount(Account $account): Training
    {
        $activity = new Training()
            ->setAccount($account)
            ->setSport($this->findSportOf($account, InternalSport::Running))
            ->setTime(time())
            ->setS(1800.0);

        $this->getTrainingRepository()
            ->save($activity);

        return $activity;
    }

    private function createTrackdataForActivity(Training $activity): Trackdata
    {
        $trackdata = new Trackdata()
            ->setActivity($activity)
            ->setAccount($activity->getAccount())
            ->setTime([100, 200, 300, 400, 500, 600])
            ->setDistance([0.3, 0.6, 0.9, 1.25, 1.6, 2.0])
            ->setHeartrate([120, 130, 140, 140, 150, 160])
            ->setCadence([90, 90, 90, 90, 90, 90]);

        $this->getTrackdataRepository()
            ->save($trackdata);

        return $trackdata;
    }

    public function testTimeSeriesInfoActionRequiresAuthentication(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);

        $this->Client->request('GET', '/activity/' . $activity->getId() . '/time-series-info');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testTimeSeriesInfoActionRendersNotPossibleWithoutTrackdata(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/' . $activity->getId() . '/time-series-info');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString(
            'Failed to start the session',
            (string) $this->Client->getResponse()
                ->getContent()
        );
    }

    public function testTimeSeriesInfoActionRendersStatisticsForAnActivityWithTrackdata(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);
        $this->createTrackdataForActivity($activity);
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/' . $activity->getId() . '/time-series-info');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString(
            'Failed to start the session',
            (string) $this->Client->getResponse()
                ->getContent()
        );
        $cells = $this->Client->getCrawler()->filter('tbody tr')->first()->filter('td');
        $this->assertStringEndsWith(' <small>%</small>', trim($cells->eq(6)->html()));
        $this->assertStringStartsWith('±', $cells->eq(7)->text());
    }

    public function testTrackdataToolsDoNotExposeAnotherAccountsTrackdata(): void
    {
        $otherAccount = $this->getDefaultAccount();
        $activity = $this->createTrainingForAccount($otherAccount);
        $activity->setPublic(true);
        $this->createTrackdataForActivity($activity);

        $this->loginClient($this->Client, $this->Account, 'default');

        foreach (['time-series-info', 'sub-segments-info'] as $tool) {
            $page = $this->Client->request('GET', '/activity/' . $activity->getId() . '/' . $tool);

            $this->assertStatusCode(200, $this->Client);
            $this->assertSame('This tool is not available for this activity.', $page->filter('p.error')->text());
        }
    }

    public function testSubSegmentInfoActionRequiresAuthentication(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);

        $this->Client->request('GET', '/activity/' . $activity->getId() . '/sub-segments-info');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testSubSegmentInfoActionRendersNotPossibleWithoutTrackdata(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/' . $activity->getId() . '/sub-segments-info');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString(
            'Failed to start the session',
            (string) $this->Client->getResponse()
                ->getContent()
        );
    }

    public function testSubSegmentInfoActionRendersStatisticsForAnActivityWithTrackdata(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);
        $this->createTrackdataForActivity($activity);
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/' . $activity->getId() . '/sub-segments-info');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString(
            'Failed to start the session',
            (string) $this->Client->getResponse()
                ->getContent()
        );
    }

    #[DataProvider('unusableSeries')]
    public function testTrackdataToolsAreNotAvailableWithoutTheRequiredSeries(string $tool, string $series): void
    {
        $activity = $this->createTrainingForAccount($this->Account);
        $trackdata = $this->createTrackdataForActivity($activity);
        $this->storeSeries($trackdata, $series, '');
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->request('GET', '/activity/' . $activity->getId() . '/' . $tool);

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('This tool is not available for this activity.', $page->filter('p.error')->text());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unusableSeries(): iterable
    {
        yield 'statistics without time' => ['time-series-info', 'time'];
        yield 'sub segments without time' => ['sub-segments-info', 'time'];
        yield 'sub segments without distance' => ['sub-segments-info', 'distance'];
    }

    #[DataProvider('invalidSeries')]
    public function testTrackdataToolsSupportInvalidValues(string $series, string $stored): void
    {
        $activity = $this->createTrainingForAccount($this->Account);
        $trackdata = $this->createTrackdataForActivity($activity);
        $this->storeSeries($trackdata, $series, $stored);
        $this->loginClient($this->Client, $this->Account, 'default');

        foreach (['time-series-info', 'sub-segments-info'] as $tool) {
            $page = $this->Client->request('GET', '/activity/' . $activity->getId() . '/' . $tool);

            $this->assertStatusCode(200, $this->Client);
            $this->assertCount(0, $page->filter('p.error'));
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidSeries(): iterable
    {
        yield 'constant distance' => ['distance', '1|1|1|1|1|1'];
        yield 'decreasing time' => ['time', '600|500|400|300|200|100'];
        yield 'negative cadence' => ['cadence', '-5|-5|-5|-5|-5|-5'];
        yield 'gaps in the heart rate' => ['heartrate', '120||x|140||160'];
    }

    private function storeSeries(Trackdata $trackdata, string $series, string $value): void
    {
        $this->getEntityManager()
            ->getConnection()
            ->update($this->getEntityManager()->getClassMetadata(Trackdata::class)->getTableName(), [
                $series => $value,
            ], [
                'activityid' => $trackdata->getActivity()?->getId(),
            ]);
        $this->getEntityManager()
            ->refresh($trackdata);
    }

    public function testTrackdataToolsSupportAnUnknownSpeedUnit(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);
        $this->createTrackdataForActivity($activity);
        $activity->getSport()->setSpeed(255);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $this->Account, 'default');

        foreach (['time-series-info', 'sub-segments-info'] as $tool) {
            $page = $this->Client->request('GET', '/activity/' . $activity->getId() . '/' . $tool);

            $this->assertStatusCode(200, $this->Client);
            $this->assertStringContainsString('km/h', $page->text());
        }
    }
}
