<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Component\Account\Gender;
use App\Component\Account\TimezoneIds;
use App\Component\Unit\PaceUnit;
use App\Entity\Account;
use App\Entity\Raceresult;
use App\Entity\Sport;
use App\Entity\Training;
use App\Repository\RaceresultRepository;
use App\Services\Configuration\ConfigurationUpdater;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class RaceResultControllerTest extends AbstractFixturesAwareWebTestCase
{
    use ClockSensitiveTrait;

    protected Account $Account;

    protected RaceresultRepository $RaceresultRepository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->getDefaultAccount();
        $this->RaceresultRepository = $this->getEntityManager()->getRepository(Raceresult::class);
    }

    protected function insertActivityFor(Account $account): Training
    {
        $sport = new Sport()
            ->setName('Test Sport')
            ->setAccount($account);

        $activity = new Training()
            ->setSport($sport)
            ->setTime(time())
            ->setS(3600.0)
            ->setAccount($account);

        $this->getEntityManager()->persist($sport);
        $this->getEntityManager()->persist($activity);
        $this->getEntityManager()->flush();

        return $activity;
    }

    protected function insertRaceResultFor(Training $activity, Account $account): Raceresult
    {
        $raceResult = new Raceresult()
            ->setAccount($account)
            ->setActivity($activity)
            ->setOfficialTime(3600.0);

        $this->RaceresultRepository->save($raceResult);

        return $raceResult;
    }

    /**
     * The HTTP client boots its own kernel with its own EntityManager for
     * every request. Changes made through that request are correctly
     * persisted to the database, but this test's own EntityManager keeps
     * serving the entity from its identity map instead of reading the
     * updated row. Clearing it forces a fresh read from the database.
     */
    protected function reloadRaceresult(int $activityId, Account $account): ?Raceresult
    {
        $this->getEntityManager()->clear();

        return $this->RaceresultRepository->findForAccount($activityId, $this->idOf($account));
    }

    public function testRaceresultFormActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/race-results/1');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testRaceresultFormActionThrowsAccessDeniedForUnknownActivity(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/race-results/314159');

        $this->assertStatusCode(403, $client);
    }

    public function testRaceresultFormActionThrowsAccessDeniedForActivityOfOtherAccount(): void
    {
        $activity = $this->insertActivityFor($this->getEmptyAccount());

        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/race-results/' . $activity->getId());

        $this->assertStatusCode(403, $client);
    }

    #[DataProvider('sportPaceUnits')]
    public function testRaceresultFormActionRendersFormForNewRaceResult(int $unitId, string $expectedPace): void
    {
        $activity = $this->insertActivityFor($this->Account);
        $activity->setDistance(12.0);
        $activity->getSport()->setSpeed($unitId);
        $this->getEntityManager()->flush();

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/race-results/' . $activity->getId());

        $this->assertStatusCode(200, $client);
        $this->assertStringContainsString($expectedPace, $crawler->filter('p:contains("This race result is linked")')->text());
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function sportPaceUnits(): iterable
    {
        yield 'typed sport pace' => [PaceUnit::SecondsPerKilometer->value, "5:00\u{A0}min/km"];
        yield 'unknown unit falls back to speed' => [999, "12.0\u{00A0}km/h"];
    }

    public function testRaceresultFormActionRendersFormForExistingRaceResult(): void
    {
        $activity = $this->insertActivityFor($this->Account);
        $this->insertRaceResultFor($activity, $this->Account);

        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/race-results/' . $activity->getId());

        $this->assertStatusCode(200, $client);
    }

    public function testRaceresultFormActionSavesValidSubmissionWithoutOfficialDistance(): void
    {
        $activity = $this->insertActivityFor($this->Account);
        $activityId = $this->idOf($activity);

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/race-results/' . $activityId);
        $token = $crawler->filter('input[name="race_result[_token]"]')
            ->attr('value');

        $client->request('POST', '/race-results/' . $activityId, [
            'race_result' => [
                '_token' => $token,
                'name' => 'City Marathon',
                'official_time' => '10800',
                'official_distance' => '',
            ],
        ]);

        $this->assertStatusCode(200, $client);

        $saved = $this->reloadRaceresult($activityId, $this->Account);

        $this->assertInstanceOf(Raceresult::class, $saved);
        $this->assertSame('City Marathon', $saved->getName());
        $this->assertNull($saved->getOfficialDistance());
    }

    public function testRaceresultFormActionSavesValidSubmissionWithOfficialDistance(): void
    {
        $activity = $this->insertActivityFor($this->Account);
        $activityId = $this->idOf($activity);

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/race-results/' . $activityId);
        $token = $crawler->filter('input[name="race_result[_token]"]')
            ->attr('value');

        $client->request('POST', '/race-results/' . $activityId, [
            'race_result' => [
                '_token' => $token,
                'name' => 'City Marathon',
                'official_time' => '10800',
                'official_distance' => '10',
                'officially_measured' => '1',
                'place_total' => '42',
            ],
        ]);

        $this->assertStatusCode(200, $client);

        $saved = $this->reloadRaceresult($activityId, $this->Account);

        $this->assertInstanceOf(Raceresult::class, $saved);
        $this->assertNotNull($saved->getOfficialDistance());
        $this->assertTrue($saved->getOfficiallyMeasured());
        $this->assertSame(42, $saved->getPlaceTotal());
    }

    private function deleteForm(KernelBrowser $client, Training $activity): Crawler
    {
        $activityId = $this->idOf($activity);
        $page = $client->request('GET', '/race-results/' . $activityId);
        $this->assertStatusCode(200, $client);

        $form = $page->filter('form[action$="/race-results/' . $activityId . '/delete"]');
        $this->assertCount(1, $form);
        $this->assertSame('post', $form->attr('method'));
        $this->assertCount(1, $page->filter('#main form[action$="/delete"]'));
        $this->assertCount(1, $page->filter('#panels'));
        $this->assertCount(0, $form->filter('.ajax'));

        return $form;
    }

    private function deleteToken(KernelBrowser $client, Training $activity): string
    {
        $token = $this->deleteForm($client, $activity)->filter('input[name="_token"]')->attr('value');
        $this->assertNotNull($token);

        return $token;
    }

    public function testRaceresultDeleteActionRequiresAuthentication(): void
    {
        $activity = $this->insertActivityFor($this->Account);
        $this->insertRaceResultFor($activity, $this->Account);
        $activityId = $this->idOf($activity);
        $client = $this->makeClient();
        $client->request('POST', '/race-results/' . $activityId . '/delete');

        $this->isSuccessful($client->getResponse(), false);
        $this->assertInstanceOf(Raceresult::class, $this->reloadRaceresult($activityId, $this->Account));
    }

    public function testRaceresultDeleteActionThrowsAccessDeniedForUnknownActivity(): void
    {
        $activity = $this->insertActivityFor($this->Account);
        $this->insertRaceResultFor($activity, $this->Account);
        $client = $this->makeAuthenticatedClient();
        $token = $this->deleteToken($client, $activity);
        $client->request('POST', '/race-results/314159/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(403, $client);
    }

    public function testRaceresultDeleteActionThrowsAccessDeniedWhenNoRaceResultExistsForActivity(): void
    {
        $activity = $this->insertActivityFor($this->Account);
        $withRace = $this->insertActivityFor($this->Account);
        $this->insertRaceResultFor($withRace, $this->Account);

        $client = $this->makeAuthenticatedClient();
        $token = $this->deleteToken($client, $withRace);
        $client->request('POST', '/race-results/' . $activity->getId() . '/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(403, $client);
    }

    public function testRaceresultDeleteActionThrowsAccessDeniedWhenRaceResultBelongsToOtherAccount(): void
    {
        $otherAccount = $this->getEmptyAccount();
        $activity = $this->insertActivityFor($otherAccount);
        $this->insertRaceResultFor($activity, $otherAccount);
        $ownActivity = $this->insertActivityFor($this->Account);
        $this->insertRaceResultFor($ownActivity, $this->Account);

        $client = $this->makeAuthenticatedClient();
        $token = $this->deleteToken($client, $ownActivity);
        $client->request('POST', '/race-results/' . $activity->getId() . '/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(403, $client);
        $activityId = $this->idOf($activity);
        $ownActivityId = $this->idOf($ownActivity);
        $this->assertInstanceOf(Raceresult::class, $this->reloadRaceresult($activityId, $otherAccount));
        $this->assertInstanceOf(Raceresult::class, $this->reloadRaceresult($ownActivityId, $this->Account));
    }

    public function testRaceresultDeleteActionRejectsSafeMethodsAndMissingInvalidOrQueryTokens(): void
    {
        $activity = $this->insertActivityFor($this->Account);
        $this->insertRaceResultFor($activity, $this->Account);
        $activityId = $this->idOf($activity);
        $client = $this->makeClient();
        $this->loginClient($client, $this->Account, 'default');
        $token = $this->deleteToken($client, $activity);
        $path = '/race-results/' . $activityId . '/delete';
        $query = $path . '?_token=' . rawurlencode($token);

        foreach (['GET', 'HEAD'] as $method) {
            $client->request($method, $query);
            $this->assertStatusCode(405, $client);
            $this->assertInstanceOf(Raceresult::class, $this->reloadRaceresult($activityId, $this->Account));
        }

        $client = $this->makeClient();
        $this->loginClient($client, $this->Account, 'default');
        $this->deleteForm($client, $activity);
        $client->request('POST', $path);
        $this->assertStatusCode(403, $client);
        $this->assertInstanceOf(Raceresult::class, $this->reloadRaceresult($activityId, $this->Account));

        $client = $this->makeClient();
        $this->loginClient($client, $this->Account, 'default');
        $this->deleteForm($client, $activity);
        $client->request('POST', $path, [
            '_token' => 'invalid',
        ]);
        $this->assertStatusCode(403, $client);
        $this->assertInstanceOf(Raceresult::class, $this->reloadRaceresult($activityId, $this->Account));

        $client = $this->makeClient();
        $this->loginClient($client, $this->Account, 'default');
        $token = $this->deleteToken($client, $activity);
        $client->request('POST', $path . '?_token=' . rawurlencode($token));
        $this->assertStatusCode(403, $client);
        $client->jsonRequest('POST', $path, [
            '_token' => $token,
        ]);
        $this->assertStatusCode(403, $client);
        $this->assertInstanceOf(Raceresult::class, $this->reloadRaceresult($activityId, $this->Account));
    }

    public function testRaceresultDeleteActionRemovesRaceResultForCorrectAccount(): void
    {
        $activity = $this->insertActivityFor($this->Account);
        $this->insertRaceResultFor($activity, $this->Account);
        $activityId = $this->idOf($activity);

        $client = $this->makeAuthenticatedClient();
        $client->submit($this->deleteForm($client, $activity)->form());

        $this->assertStatusCode(200, $client);
        $this->assertNull($this->reloadRaceresult($activityId, $this->Account));
    }

    public function testPerformanceChartActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/race-results/performance-chart');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testPerformanceChartActionIsAccessibleForLoggedInUser(): void
    {
        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/race-results/performance-chart');

        $this->assertStatusCode(200, $client);
        $this->assertCount(1, $crawler->filter('[data-runalyze-race-performance]'));
        $this->assertSame(
            [
                'ageGrade' => 'Age grade',
                'bestResult' => 'Best result',
                'date' => 'Date',
                'pace' => 'Pace',
                'result' => 'Result',
            ],
            json_decode((string) $crawler->filter('[data-runalyze-race-performance]')->attr('data-runalyze-race-performance'), true, flags: JSON_THROW_ON_ERROR)['labels']
        );
        $data = json_decode((string) $crawler->filter('[data-runalyze-race-performance]')->attr('data-runalyze-race-performance'), true, flags: JSON_THROW_ON_ERROR);
        $times = array_combine(array_map(static fn (float $km): string => (string) $km, $data['mainDistances']), $data['ageStandardTimes']);
        $this->assertEqualsWithDelta(205.8, $times['1.5'], 1e-10);
        $this->assertEqualsWithDelta(227.0, $times['1.61'], 1e-10);
        $this->assertEqualsWithDelta(1584.0, $times[10], 1e-10);
        $chart = $crawler->filter('[data-runalyze-race-performance]')->text();
        $this->assertStringContainsString('Runalyze v2.2.0 / WMA', $chart);
        $this->assertStringContainsString('Alan Jones / USATF (2025)', $chart);
        $this->assertCount(1, $crawler->filter('[data-runalyze-race-plot]'));
        $this->assertCount(1, $crawler->filter('[data-runalyze-race-pb]'));
        $this->assertCount(1, $crawler->filter('[data-runalyze-race-standard]'));
        $this->assertCount(1, $crawler->filter('[data-runalyze-race-year]'));
        $this->assertSame(['agegrade', 'vo2max', 'pace'], $crawler->filter('[data-runalyze-race-value] option')->extract(['value']));
        $this->assertSame(['all'], $crawler->filter('[data-runalyze-race-year] option')->extract(['value']));
    }

    /**
     * @param list<string> $expectedYears
     */
    #[TestWith(['UTC', ['all', '2025', '2024']])]
    #[TestWith(['Europe/Berlin', ['all', '2026', '2025', '2024']])]
    #[TestWith(['America/Los_Angeles', ['all', '2025', '2024']])]
    public function testPerformanceChartActionOffersYearsFromFirstActivity(string $timezone, array $expectedYears): void
    {
        self::mockTime('2025-12-31 23:30:00 UTC');
        $this->Account->setTimezone(TimezoneIds::idOf($timezone));
        $activity = $this->getActivityForDefaultAccount(new DateTimeImmutable('2024-01-01 00:15 UTC')->getTimestamp());
        $this->getEntityManager()->persist($activity);
        $this->getEntityManager()->flush();
        self::getContainer()->get(ConfigurationUpdater::class)->updateStartTime($this->Account, $activity->getTime());

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/race-results/performance-chart');

        $this->assertStatusCode(200, $client);
        $this->assertSame($expectedYears, $crawler->filter('[data-runalyze-race-year] option')->extract(['value']));
    }

    public function testPerformanceChartActionUsesAccountSpecificLookupWhenGenderAndBirthYearAreKnown(): void
    {
        $this->Account
            ->setGender(Gender::Female)
            ->setBirthyear((int) date('Y') - 30);
        $this->getEntityManager()->persist($this->Account);
        $this->getEntityManager()->flush();

        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/race-results/performance-chart');

        $this->assertStatusCode(200, $client);
    }
}
