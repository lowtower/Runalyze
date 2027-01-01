<?php

declare(strict_types=1);

namespace App\Tests\Controller\Tools;

use App\Component\Account\TimezoneIds;
use App\Component\Tool\DatabaseCleanup\EquipmentStatisticsUpdater;
use App\Component\Tool\DatabaseCleanup\JobGeneral;
use App\Component\Unit\PaceUnit;
use App\Entity\Account;
use App\Entity\Conf;
use App\Entity\Equipment;
use App\Entity\EquipmentType;
use App\Entity\Raceresult;
use App\Entity\Sport;
use App\Entity\Training;
use App\Entity\Type;
use App\Entity\User;
use App\Message\PosterGenerationMessage;
use App\Services\Configuration\ConfigurationManager;
use App\Services\Configuration\ConfigurationUpdater;
use App\Services\HeartRateStatisticsUpdater;
use App\Services\Recalculation\RecalculationManager;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use App\Tests\Fake\FakeTranslator;
use DateTimeImmutable;
use InvalidArgumentException;
use Iterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class ToolsControllerTest extends AbstractFixturesAwareWebTestCase
{
    use ClockSensitiveTrait;

    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        self::getContainer()->get('app.cache.generation')->clear();
        $this->Account = $this->getDefaultAccount();
    }

    protected function getPathToPosterFiles(): string
    {
        return self::getContainer()->getParameter('app.data_directory') . '/poster/';
    }

    protected function insertActivityForSportAndYear(Sport $sport, int $year): void
    {
        $activity = new Training()
            ->setSport($sport)
            ->setTime(new DateTimeImmutable($year . '-06-15 12:00')->getTimestamp())
            ->setS(3600.0)
            ->setDistance(10.0)
            ->setAccount($this->Account);

        $this->getEntityManager()->persist($activity);
        $this->getEntityManager()->flush();
    }

    protected function findOptionValueByText(Crawler $options, string $text): string
    {
        $value = $options->reduce(fn ($node): bool => trim($node->text()) === $text)
            ->first()
            ->attr('value');
        $this->assertNotNull($value);

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    protected function posterFormData(string $token, string $yearOptionValue, string $sportOptionValue): array
    {
        return [
            'poster' => [
                '_token' => $token,
                'postertype' => ['heatmap'],
                'year' => $yearOptionValue,
                'title' => 'Test',
                'sport' => $sportOptionValue,
                'size' => '4000',
                'backgroundColor' => '#222222',
                'trackColor' => '#4DD2FF',
                'textColor' => '#FFFFFF',
                'raceColor' => '#FFFF00',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws \JsonException if the response is not valid JSON
     */
    protected function decodeJsonResponse(KernelBrowser $client): array
    {
        return json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testTableGeneralPaceActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/tools/tables/general-pace');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testTableGeneralPaceActionIsAccessibleForLoggedInUser(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/tools/tables/general-pace');

        $this->assertStatusCode(200, $client);
    }

    public function testTableVo2maxRaceResultActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/tools/tables/vo2max');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testTableVo2maxRaceResultActionIsAccessibleForLoggedInUser(): void
    {
        $client = $this->makeAuthenticatedClient();
        $page = $client->request('GET', '/tools/tables/vo2max');

        $this->assertStatusCode(200, $client);
        $this->assertCount(51, $page->filter('#main tbody:last-of-type tr'));
        $this->assertStringContainsString('19:56', $page->filter('#main tbody:last-of-type tr')->eq(20)->text());
    }

    public function testTableVo2maxRaceResultActionIsAlsoReachableViaShortRoute(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/tools/tables');

        $this->assertStatusCode(200, $client);
    }

    public function testTableVo2maxPaceActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/tools/tables/vo2max-pace');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testTableVo2maxPaceActionIsAccessibleForLoggedInUser(): void
    {
        $this->getDefaultAccountsRunningSport()->setSpeed(PaceUnit::MilesPerHour->value);
        $this->getEntityManager()->flush();
        $client = $this->makeAuthenticatedClient();
        $page = $client->request('GET', '/tools/tables/vo2max-pace');

        $this->assertStatusCode(200, $client);
        $this->assertStringContainsString('All paces are in mph.', $page->filter('#pace-unit')->text());
    }

    public function testVo2maxPaceTableIgnoresAnotherAccountsConfiguredSport(): void
    {
        $sport = new Sport()
            ->setAccount($this->getEmptyAccount())
            ->setSpeed(PaceUnit::MilesPerHour->value);
        $this->getEntityManager()->persist($sport);
        $this->getEntityManager()->flush();

        $setting = $this->getEntityManager()->getRepository(Conf::class)->findOneBy([
            'account' => $this->Account,
            'key' => 'RUNNINGSPORT',
        ]);
        $this->assertInstanceOf(Conf::class, $setting);
        $setting->setValue((string) $sport->getId());
        $this->getEntityManager()->flush();

        $client = $this->makeAuthenticatedClient();
        $page = $client->request('GET', '/tools/tables/vo2max-pace');

        $this->assertStatusCode(200, $client);
        $this->assertStringContainsString('All paces are in km/h.', $page->filter('#pace-unit')->text());
    }

    public function testAnovaActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/tools/anova');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testAnovaActionIsAccessibleForLoggedInUser(): void
    {
        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/tools/anova');

        $this->assertStatusCode(200, $client);
        $this->assertCount(2, $crawler->filter('#anova_dateSelect option[value]'));
    }

    #[DataProvider('provideAnalysisForms')]
    public function testAnalysisEndsOnTheLocalDateOfTheAccount(string $path, string $form): void
    {
        self::mockTime('2026-07-14 22:30:00 UTC');
        $this->Account->setTimezone(TimezoneIds::idOf('Europe/Berlin'));
        $this->getEntityManager()->flush();
        $client = $this->makeAuthenticatedClient();

        $page = $client->request('GET', $path);

        $this->assertStatusCode(200, $client);
        $this->assertSame('2026-01-15', $page->filter('#' . $form . '_dateFrom')->attr('value'));
        $this->assertSame('2026-07-15', $page->filter('#' . $form . '_dateTo')->attr('value'));
    }

    /**
     * @return Iterator<string, array{string, string}>
     */
    public static function provideAnalysisForms(): Iterator
    {
        yield 'ANOVA' => ['/tools/anova', 'anova'];
        yield 'trend analysis' => ['/tools/trend-analysis', 'trend_analysis'];
    }

    public function testAnovaActionReturnsResultsForValidSubmission(): void
    {
        $sport = $this->getDefaultAccountsRunningSport();

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/tools/anova');

        $token = $crawler->filter('input[name="anova[_token]"]')
            ->attr('value');
        $sportOptionValue = $crawler->filter('#anova_sport option[data-id="' . $sport->getId() . '"]')->attr('value');
        $groupByValue = $crawler->filter('#anova_valueToGroupBy option')
            ->first()
            ->attr('value');
        $lookAtValue = $crawler->filter('#anova_valueToLookAt option')
            ->first()
            ->attr('value');

        $client->request('POST', '/tools/anova', [
            'anova' => [
                '_token' => $token,
                'dateFrom' => '2020-01-01',
                'dateTo' => '2026-12-31',
                'sport' => [$sportOptionValue],
                'type' => [],
                'valueToGroupBy' => $groupByValue,
                'valueToLookAt' => $lookAtValue,
            ],
        ]);

        $this->assertStatusCode(200, $client);

        $responseData = $this->decodeJsonResponse($client);

        $this->assertArrayHasKey('formatter', $responseData);
        $this->assertArrayHasKey('kind', $responseData['formatter']);
        $this->assertArrayHasKey('unit', $responseData['formatter']);
        $this->assertArrayNotHasKey('tickFormatter', $responseData);
        $this->assertArrayHasKey('groups', $responseData);
    }

    public function testAnovaGroupsTheSameActivityBySportTypeAndEquipment(): void
    {
        $manager = $this->getEntityManager();
        $running = $this->getDefaultAccountsRunningSport();
        $shoes = $running->getMainEquipmenttype();
        $this->assertInstanceOf(EquipmentType::class, $shoes);
        $type = $manager->getRepository(Type::class)->findOneBy([
            'account' => $this->Account,
            'sport' => $running,
            'name' => 'Jogging',
        ]);
        $this->assertInstanceOf(Type::class, $type);
        $pair = new Equipment()->setAccount($this->Account)->setType($shoes)->setName('Trail shoes');
        $manager->persist($pair);
        $manager->persist($this->getActivityForDefaultAccount(strtotime('2024-06-15 UTC'), distance: 8.5)
            ->setType($type)->addEquipment($pair));
        $manager->flush();

        $client = $this->makeAuthenticatedClient();
        foreach ([
            'Sport type' => 'Running',
            'Activity type' => 'Jogging',
            'Shoes' => 'Trail shoes',
        ] as $group => $label) {
            $page = $client->request('GET', '/tools/anova');
            $client->request('POST', '/tools/anova', [
                'anova' => [
                    '_token' => $page->filter('input[name="anova[_token]"]')->attr('value'),
                    'dateFrom' => '2024-01-01',
                    'dateTo' => '2024-12-31',
                    'sport' => [$this->findOptionValueByText($page->filter('#anova_sport option'), 'Running')],
                    'type' => [],
                    'valueToGroupBy' => $this->findOptionValueByText($page->filter('#anova_valueToGroupBy option'), $group),
                    'valueToLookAt' => $this->findOptionValueByText($page->filter('#anova_valueToLookAt option'), 'Distance'),
                ],
            ]);

            $this->assertStatusCode(200, $client);
            $groups = $this->decodeJsonResponse($client)['groups'];
            $this->assertSame([8.5], array_column($groups, 'data', 'label')[$label]);
        }
    }

    public function testAnovaActionReturnsProblemJsonForInvalidSubmission(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('POST', '/tools/anova', [
            'anova' => [
                '_token' => 'invalid-token',
            ],
        ]);

        $this->assertStatusCode(200, $client);
        $this->assertJsonStringEqualsJsonString(
            json_encode([
                'status' => 'There was a problem.',
            ], JSON_THROW_ON_ERROR),
            (string) $client->getResponse()
                ->getContent()
        );
    }

    public function testTrendAnalysisActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/tools/trend-analysis');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testTrendAnalysisActionIsAccessibleForLoggedInUser(): void
    {
        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/tools/trend-analysis');

        $this->assertStatusCode(200, $client);
        $this->assertCount(2, $crawler->filter('#trend_analysis_dateSelect option[value]'));
    }

    /**
     * @return iterable<string, array{string, string, string, int, string}>
     */
    public static function periodSelectors(): iterable
    {
        foreach ([
            'ANOVA' => ['anova', 'anova_dateSelect'],
            'trend analysis' => ['trend-analysis', 'trend_analysis_dateSelect'],
        ] as $name => [$route, $selector]) {
            yield $name . ' in UTC' => [$route, $selector, 'UTC', 2025, '2025-12-31'];
            yield $name . ' in Berlin' => [$route, $selector, 'Europe/Berlin', 2026, '2026-01-01'];
        }
    }

    #[DataProvider('periodSelectors')]
    public function testPeriodSelectorOffersYearsAndEntirePeriodForActivityHistory(string $route, string $selector, string $timezone, int $currentYear, string $today): void
    {
        self::mockTime('2025-12-31 23:30:00 UTC');
        $this->Account->setTimezone(TimezoneIds::idOf($timezone));
        $activity = $this->getActivityForDefaultAccount(new DateTimeImmutable('2024-06-15 12:00 UTC')->getTimestamp());
        $this->getEntityManager()->persist($activity);
        $this->getEntityManager()->flush();
        self::getContainer()->get(ConfigurationUpdater::class)->updateStartTime($this->Account, $activity->getTime());

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/tools/' . $route);

        $this->assertStatusCode(200, $client);
        $options = $crawler->filter('#' . $selector . ' option[value]')->extract(['value']);
        $years = range($currentYear, 2024);
        $this->assertCount(count($years) + 3, $options);
        $localDate = new DateTimeImmutable($today . ' UTC');
        $this->assertSame([
            $localDate->modify('-6 months')->format('Y-m-d') . '/' . $today,
            $localDate->modify('-12 months')->format('Y-m-d') . '/' . $today,
        ], array_slice($options, 0, 2));
        $this->assertSame([
            ...array_map(static fn (int $year): string => $year . '-01-01/' . $year . '-12-31', $years),
            '2024-06-15/' . $today,
        ], array_slice($options, 2));
    }

    public function testTrendAnalysisActionReturnsResultsForValidSubmission(): void
    {
        $sport = $this->getDefaultAccountsRunningSport();

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/tools/trend-analysis');

        $token = $crawler->filter('input[name="trend_analysis[_token]"]')
            ->attr('value');
        $sportOptionValue = $crawler->filter('#trend_analysis_sport option[data-id="' . $sport->getId() . '"]')->attr('value');
        $lookAtValue = $crawler->filter('#trend_analysis_valueToLookAt option')
            ->first()
            ->attr('value');

        $client->request('POST', '/tools/trend-analysis', [
            'trend_analysis' => [
                '_token' => $token,
                'dateFrom' => '2020-01-01',
                'dateTo' => '2026-12-31',
                'sport' => [$sportOptionValue],
                'type' => [],
                'valueToLookAt' => $lookAtValue,
            ],
        ]);

        $this->assertStatusCode(200, $client);

        $responseData = $this->decodeJsonResponse($client);

        $this->assertArrayHasKey('formatter', $responseData);
        $this->assertArrayHasKey('kind', $responseData['formatter']);
        $this->assertArrayHasKey('unit', $responseData['formatter']);
        $this->assertArrayNotHasKey('tickFormatter', $responseData);
        $this->assertSame([
            'from' => strtotime('2020-01-01 00:00:00 UTC'),
            'to' => strtotime('2026-12-31 23:59:00 UTC'),
        ], $responseData['range']);
        $this->assertArrayHasKey('values', $responseData);
    }

    public function testTrendAnalysisShowsTheTrainingLoadOfActivitiesThatHaveOne(): void
    {
        $withLoad = $this->getActivityForDefaultAccount(new DateTimeImmutable('2024-06-15 12:00 UTC')->getTimestamp());
        $withLoad->setFitLoadPeak(142);
        $withoutLoad = $this->getActivityForDefaultAccount(new DateTimeImmutable('2024-06-16 12:00 UTC')->getTimestamp());
        $this->getEntityManager()->persist($withLoad);
        $this->getEntityManager()->persist($withoutLoad);
        $this->getEntityManager()->flush();

        $client = $this->makeAuthenticatedClient();
        $form = $client->request('GET', '/tools/trend-analysis')
            ->filter('form[name="trend_analysis"]')
            ->form([
                'trend_analysis[dateFrom]' => '2024-01-01',
                'trend_analysis[dateTo]' => '2024-12-31',
                'trend_analysis[valueToLookAt]' => 'fit_load_peak',
            ]);
        $client->request('POST', '/tools/trend-analysis', $form->getPhpValues());

        $this->assertStatusCode(200, $client);
        $this->assertSame([
            $withLoad->getTime() => 142,
        ], $this->decodeJsonResponse($client)['values']);
    }

    public function testTrendAnalysisActionReturnsProblemJsonForInvalidSubmission(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('POST', '/tools/trend-analysis', [
            'trend_analysis' => [
                '_token' => 'invalid-token',
            ],
        ]);

        $this->assertStatusCode(200, $client);
        $this->assertJsonStringEqualsJsonString(
            json_encode([
                'status' => 'There was a problem.',
            ], JSON_THROW_ON_ERROR),
            (string) $client->getResponse()
                ->getContent()
        );
    }

    public function testPosterActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/tools/poster');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testPosterActionIsAccessibleForLoggedInUser(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/tools/poster');

        $this->assertStatusCode(200, $client);
    }

    #[TestWith(['UTC', 2024])]
    #[TestWith(['Europe/Berlin', 2025])]
    public function testPosterFormPreselectsHeatmapAndPreviousYear(string $timezone, int $previousYear): void
    {
        self::mockTime('2025-12-31 23:30:00 UTC');
        $this->Account->setTimezone(TimezoneIds::idOf($timezone));
        $this->getEntityManager()->flush();
        $this->insertActivityForSportAndYear($this->getDefaultAccountsRunningSport(), $previousYear);
        $this->insertActivityForSportAndYear($this->getDefaultAccountsRunningSport(), $previousYear);

        $crawler = $this->makeAuthenticatedClient()->request('GET', '/tools/poster');

        $this->assertSame(['heatmap'], $crawler->filter('input[name="poster[postertype][]"][checked]')->extract(['value']));
        $this->assertSame((string) $previousYear, $crawler->filter('#poster_year option[selected]')->text());
    }

    public function testPosterActionQueuesGenerationForValidSubmissionWithEnoughActivities(): void
    {
        $runningSport = $this->getDefaultAccountsRunningSport();
        $year = (int) date('Y') - 2;

        $this->insertActivityForSportAndYear($runningSport, $year);
        $this->insertActivityForSportAndYear($runningSport, $year);

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/tools/poster');

        $token = $crawler->filter('input[name="poster[_token]"]')
            ->attr('value');
        $this->assertNotNull($token);
        $sportOptionValue = $this->findOptionValueByText($crawler->filter('#poster_sport option'), $runningSport->getName());
        $yearOptionValue = $this->findOptionValueByText($crawler->filter('#poster_year option'), (string) $year);

        $client->request('POST', '/tools/poster', $this->posterFormData($token, $yearOptionValue, $sportOptionValue));

        $this->assertStatusCode(303, $client);
        $this->assertStringContainsString('has been queued', $client->followRedirect()->filter('.flash-messages')->text());

        $this->assertQueuedMessageCount(1, 'poster');
        $message = $this->getQueuedMessages('poster')[0]->getMessage();
        $this->assertInstanceOf(PosterGenerationMessage::class, $message);
        $this->assertSame($this->Account->getId(), $message->getAccountId());
        $this->assertSame($year, $message->getYear());
        $this->assertSame($runningSport->getId(), $message->getSportId());
        $this->assertSame('4000', $message->getSize());
        $this->assertSame(['heatmap'], $message->getTypes());
        $this->assertSame('Test', $message->getTitle());
    }

    public function testPosterRateLimitBlocksAdditionalJobsButAllowsReadingThePosterPage(): void
    {
        $runningSport = $this->getDefaultAccountsRunningSport();
        $year = (int) date('Y') - 2;
        $this->insertActivityForSportAndYear($runningSport, $year);
        $this->insertActivityForSportAndYear($runningSport, $year);

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/tools/poster');
        $token = $crawler->filter('input[name="poster[_token]"]')->attr('value');
        $this->assertNotNull($token);
        $sportOptionValue = $this->findOptionValueByText($crawler->filter('#poster_sport option'), $runningSport->getName());
        $yearOptionValue = $this->findOptionValueByText($crawler->filter('#poster_year option'), (string) $year);

        $client->request('POST', '/tools/poster', $this->posterFormData($token, $yearOptionValue, 'invalid'));
        $this->assertStatusCode(200, $client);
        $this->assertQueuedMessageCount(0, 'poster');

        foreach ([
            'postertype' => [],
            'size' => '',
            'title' => 'Twelve chars',
            'trackColor' => 'invalid',
        ] as $field => $value) {
            $data = $this->posterFormData($token, $yearOptionValue, $sportOptionValue);
            $data['poster'][$field] = $value;
            $client->request('POST', '/tools/poster', $data);
            $this->assertStatusCode(200, $client);
            $this->assertQueuedMessageCount(0, 'poster');
        }

        for ($attempt = 0; $attempt < 10; ++$attempt) {
            $client->request('POST', '/tools/poster', $this->posterFormData($token, $yearOptionValue, $sportOptionValue));
            $this->assertStatusCode(303, $client);
            $this->assertQueuedMessageCount($attempt + 1, 'poster');
        }

        $client->setServerParameter('REMOTE_ADDR', '198.51.100.51');
        $client->request('GET', '/tools/poster');
        $this->assertStatusCode(200, $client);
        $client->request('POST', '/tools/poster', $this->posterFormData($token, $yearOptionValue, $sportOptionValue));
        $this->assertStatusCode(429, $client);
        $retryAfter = $client->getResponse()->headers->get('Retry-After');
        $this->assertNotNull($retryAfter);
        $this->assertStringEndsWith(' GMT', $retryAfter);
        $this->assertGreaterThan(time(), strtotime($retryAfter));
        $this->assertQueuedMessageCount(10, 'poster');
    }

    public function testPosterActionShowsFlashErrorWhenNotEnoughActivitiesForChosenSport(): void
    {
        $runningSport = $this->getDefaultAccountsRunningSport();
        $cyclingSport = $this->getDefaultAccountsCyclingSport();
        $year = (int) date('Y') - 3;

        $this->insertActivityForSportAndYear($runningSport, $year);
        $this->insertActivityForSportAndYear($cyclingSport, $year);

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/tools/poster');

        $token = $crawler->filter('input[name="poster[_token]"]')
            ->attr('value');
        $this->assertNotNull($token);
        $sportOptionValue = $this->findOptionValueByText($crawler->filter('#poster_sport option'), $runningSport->getName());
        $yearOptionValue = $this->findOptionValueByText($crawler->filter('#poster_year option'), (string) $year);

        $client->request('POST', '/tools/poster', $this->posterFormData($token, $yearOptionValue, $sportOptionValue));

        $this->assertStatusCode(200, $client);
        $this->assertQueuedMessageCount(0, 'poster');
    }

    public function testPosterActionShowsNoPostersMessageWhenListIsEmpty(): void
    {
        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/tools/poster');

        $this->assertStatusCode(200, $client);
        $this->assertStringContainsString('no posters so far', $crawler->filter('#main #tools-page')->text());
    }

    public function testPosterActionListsPreviouslyGeneratedPosterFile(): void
    {
        $filesystem = new Filesystem();
        $posterPath = $this->getPathToPosterFiles();
        $residualFilename = 'test-poster-heatmap.png';
        $internalFilename = $this->Account->getId() . '-' . $residualFilename;

        $filesystem->mkdir($posterPath);
        $filesystem->dumpFile($posterPath . $internalFilename, 'fake poster content');

        try {
            $client = $this->makeAuthenticatedClient();
            $crawler = $client->request('GET', '/tools/poster');

            $this->assertStatusCode(200, $client);
            $this->assertStringContainsString($residualFilename, $crawler->filter('#poster-list')->text());
        } finally {
            $filesystem->remove($posterPath . $internalFilename);
        }
    }

    public function testPosterDownloadActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/tools/poster/does-not-exist.png');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testPosterDownloadActionThrowsNotFoundForMissingFile(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/tools/poster/does-not-exist.png');

        $this->assertStatusCode(404, $client);
    }

    public function testPosterDownloadActionSucceedsForOwnFile(): void
    {
        $filesystem = new Filesystem();
        $posterPath = $this->getPathToPosterFiles();
        $residualFilename = 'test-download-poster.png';
        $internalFilename = $this->Account->getId() . '-' . $residualFilename;

        $filesystem->mkdir($posterPath);
        $filesystem->dumpFile($posterPath . $internalFilename, 'fake poster content');

        try {
            $client = $this->makeAuthenticatedClient();
            $client->request('GET', '/tools/poster/' . $residualFilename);

            $this->assertStatusCode(200, $client);
            $this->assertSame('image/png', $client->getResponse()->headers->get('Content-type'));
            $this->assertSame('fake poster content', $client->getResponse()->getContent());
        } finally {
            $filesystem->remove($posterPath . $internalFilename);
        }
    }

    public function testPosterDownloadActionDoesNotServeFileOfAnotherAccount(): void
    {
        $filesystem = new Filesystem();
        $posterPath = $this->getPathToPosterFiles();
        $residualFilename = 'test-foreign-poster.png';
        $internalFilename = $this->getEmptyAccount()
            ->getId() . '-' . $residualFilename;

        $filesystem->mkdir($posterPath);
        $filesystem->dumpFile($posterPath . $internalFilename, 'foreign poster content');

        try {
            $client = $this->makeAuthenticatedClient();
            $client->request('GET', '/tools/poster/' . $residualFilename);

            $this->assertStatusCode(404, $client);
        } finally {
            $filesystem->remove($posterPath . $internalFilename);
        }
    }

    public function testVo2maxAnalysisActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/tools/vo2max-analysis');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testVo2maxAnalysisActionRendersEmptyResultsForAccountWithoutRaceResults(): void
    {
        $client = $this->makeAuthenticatedClient();
        $page = $client->request('GET', '/tools/vo2max-analysis');

        $this->assertStatusCode(200, $client);
        $this->assertCount(0, $page->filter('template[data-runalyze-command="set-overlay-big-size"]'));
        $this->assertCount(0, $page->filter('#vo2maxAnalysisTable'));
        $this->assertStringContainsString('You did not run any races.', $page->filter('#main #tools-page')->text());
        $this->assertCount(1, $page->filter('#panels'));

        $fragment = $client->xmlHttpRequest('GET', '/tools/vo2max-analysis');

        $this->assertStatusCode(200, $client);
        $this->assertCount(0, $fragment->filter('template[data-runalyze-command="set-overlay-big-size"]'));
        $this->assertStringContainsString('You did not run any races.', $fragment->text());
    }

    public function testVo2maxAnalysisOnlyIncludesRacesOwnedByTheActivityAccount(): void
    {
        foreach ([
            'Own race' => $this->Account,
            'Foreign race' => $this->getEmptyAccount(),
        ] as $title => $raceOwner) {
            $activity = $this->getActivityForDefaultAccount(1700000000, 2400, 10.0)
                ->setTitle($title)
                ->setPulseAvg(160)
                ->setUseVO2max(true);
            $this->getEntityManager()->persist($activity);
            $this->getEntityManager()->flush();
            $this->getEntityManager()->persist(new Raceresult()->fillFromActivity($activity)->setAccount($raceOwner));
        }
        $this->getEntityManager()->flush();

        $client = $this->makeAuthenticatedClient();
        $page = $client->request('GET', '/tools/vo2max-analysis');

        $this->assertStatusCode(200, $client);
        $rows = $page->filter('#vo2maxAnalysisTable tbody tr');
        $this->assertCount(1, $rows);
        $this->assertSame("Own race 14.11.2023 · 10,000\u{A0}km · 160 bpm", $rows->filter('td')->first()->text());
    }

    public function testVo2maxAnalysisSortsTheRacesAndSplitsThemIntoPages(): void
    {
        foreach (range(1, 21) as $kilometers) {
            $activity = $this->getActivityForDefaultAccount(1700000000 - 86400 * $kilometers, 300 * $kilometers, $kilometers)
                ->setTitle('Race ' . $kilometers)
                ->setPulseAvg(160);
            $this->getEntityManager()->persist($activity);
            $this->getEntityManager()->flush();
            $this->getEntityManager()->persist(new Raceresult()->fillFromActivity($activity)->setAccount($this->Account));
        }
        $this->getEntityManager()->flush();

        $client = $this->makeAuthenticatedClient();
        $names = static fn (Crawler $page): array => $page->filter('#vo2maxAnalysisTable tbody strong:first-child')->reduce(
            static fn (Crawler $node): bool => str_starts_with($node->text(), 'Race')
        )->extract(['_text']);

        $page = $client->request('GET', '/tools/vo2max-analysis');
        $this->assertSame('Race 1', $names($page)[0]);
        $this->assertCount(20, $names($page));

        $page = $client->request('GET', '/tools/vo2max-analysis?sort=distance');
        $this->assertSame('Race 21', $names($page)[0]);

        $page = $client->click($page->selectLink('Distance (descending)')->link());
        $this->assertSame('Race 1', $names($page)[0]);

        $page = $client->click($page->filter('a[aria-label="Next page"]')->link());
        $this->assertSame(['Race 21'], $names($page));

        $client->request('GET', '/tools/vo2max-analysis?sort=unknown');
        $this->assertStatusCode(404, $client);
    }

    public function testCleanupActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/tools/cleanup');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testCleanupActionIsAccessibleForLoggedInUser(): void
    {
        $client = $this->makeAuthenticatedClient();
        $page = $client->request('GET', '/tools/cleanup');

        $this->assertStatusCode(200, $client);
        $form = $page->filter('#main form#database-cleanup:not(.ajax)');
        $this->assertCount(1, $form);
        $this->assertCount(3, $form->filter('label sub'));
        $this->assertCount(13, $form->filter('input[type="checkbox"]:not([disabled])'));
        $this->assertCount(1, $form->filter('button[type="submit"]:not([disabled])'));

        $fragment = $client->xmlHttpRequest('GET', '/tools/cleanup');

        $this->assertStatusCode(200, $client);
        $this->assertCount(1, $fragment->filter('form#database-cleanup:not(.ajax)'));
        $this->assertCount(0, $fragment->filter('#main'));
    }

    #[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
    public function testCleanupRecalculatesOnlyActivitiesOfTheAccount(): void
    {
        $accountId = $this->idOf($this->Account);
        $otherAccountId = $this->idOf($this->getEmptyAccount());
        $this->Client->catchExceptions(false);
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->request('GET', '/tools/cleanup');
        $this->assertStatusCode(200, $this->Client);
        $token = (string) $page->filter('input[name="database_cleanup[_token]"]')->attr('value');
        $this->assertNotSame('', $token);

        $this->Client->request('POST', '/tools/cleanup', [
            'database_cleanup' => [
                '_token' => $token,
                'internals' => '1',
                'vo2maxCorrector' => '1',
                'vo2max' => '1',
                'endurance' => '1',
                'trimp' => '1',
            ],
        ]);
        $this->assertStatusCode(303, $this->Client);
        $this->assertCount(7, $this->Client->followRedirect()->filter('#cleanup-job-result li'));

        $connection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $runningSport = self::getContainer()->get(ConfigurationManager::class)->getList($this->Account)->getGeneral()->getRunningSport();
        $connection->beginTransaction();

        try {
            $activities = [];
            $routes = [];

            foreach ([$accountId, $otherAccountId] as $ownerId) {
                if ($connection->fetchOne('SELECT id FROM runalyze_account WHERE id = ?', [$ownerId]) === false) {
                    $username = uniqid('cleanup-', true);
                    $connection->insert('runalyze_account', [
                        'id' => $ownerId,
                        'username' => $username,
                        'mail' => $username . '@example.test',
                    ]);
                }

                $connection->insert('runalyze_route', [
                    'accountid' => $ownerId,
                    'elevations_original' => '100|125|100',
                    'elevation' => 999,
                    'elevation_up' => 999,
                    'elevation_down' => 999,
                ]);
                $routes[$ownerId] = (int) $connection->lastInsertId();

                $connection->insert('runalyze_training', [
                    'accountid' => $ownerId,
                    'sportid' => $runningSport,
                    'routeid' => $routes[$ownerId],
                    'time' => 1477839906,
                    'distance' => 10,
                    's' => 3600,
                    'pulse_avg' => 150,
                    'elevation' => 999,
                    'vo2max' => 0,
                    'vo2max_by_time' => 0,
                    'vo2max_with_elevation' => 0,
                    'trimp' => 17,
                ]);
                $activities[$ownerId] = (int) $connection->lastInsertId();
            }

            $this->Client->request('POST', '/tools/cleanup', [
                'database_cleanup' => [
                    '_token' => $token,
                    'activityElevation' => '1',
                    'activityElevationOverwrite' => '1',
                    'activityVO2max' => '1',
                    'activityTrimp' => '1',
                ],
            ]);
            $this->assertStatusCode(303, $this->Client);
            $this->assertCount(2, $this->Client->followRedirect()->filter('#cleanup-job-result li'));

            $route = $connection->fetchNumeric('SELECT elevation, elevation_up, elevation_down FROM runalyze_route WHERE id = ?', [$routes[$accountId]]);
            $this->assertIsArray($route);
            $this->assertSame([25, 25, 25], array_map(intval(...), $route));

            $activity = $connection->fetchAssociative('SELECT elevation, vo2max, vo2max_by_time, vo2max_with_elevation, trimp FROM runalyze_training WHERE id = ?', [$activities[$accountId]]);
            $this->assertIsArray($activity);
            $this->assertSame(25, (int) $activity['elevation']);
            $this->assertGreaterThan(0, (float) $activity['vo2max']);
            $this->assertGreaterThan(0, (float) $activity['vo2max_by_time']);
            $this->assertGreaterThan(0, (float) $activity['vo2max_with_elevation']);
            $this->assertGreaterThan(17, (int) $activity['trimp']);

            $foreignRoute = $connection->fetchNumeric('SELECT elevation, elevation_up, elevation_down FROM runalyze_route WHERE id = ?', [$routes[$otherAccountId]]);
            $this->assertIsArray($foreignRoute);
            $this->assertSame([999, 999, 999], array_map(intval(...), $foreignRoute));

            $foreignActivity = $connection->fetchNumeric('SELECT elevation, vo2max, vo2max_by_time, vo2max_with_elevation, trimp FROM runalyze_training WHERE id = ?', [$activities[$otherAccountId]]);
            $this->assertIsArray($foreignActivity);
            $this->assertSame([999, 0, 0, 0, 17], array_map(intval(...), $foreignActivity));
        } finally {
            $connection->rollBack();
        }
    }

    public function testCleanupRecalculatesStartTimeForAuthenticatedAccount(): void
    {
        $otherAccount = $this->getEmptyAccount();
        $updater = self::getContainer()->get(ConfigurationUpdater::class);
        $updater->updateStartTime($this->Account, 987654321);
        $updater->updateStartTime($otherAccount, 111111111);
        $updater->updateMaximalHeartRate($this->Account, 180);
        $updater->updateRestingHeartRate($this->Account, 45);
        $updater->updateMaximalHeartRate($otherAccount, 190);
        $updater->updateRestingHeartRate($otherAccount, 55);

        $em = $this->getEntityManager();
        $em->persist($this->getActivityForDefaultAccount(123456789));
        $em->persist($this->getActivityForDefaultAccount(234567890));
        $em->persist($this->getActivityForDefaultAccount()->setTime(0));
        $em->flush();

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/tools/cleanup');
        $token = $crawler->filter('input[name="database_cleanup[_token]"]')->attr('value');

        $client->request('POST', '/tools/cleanup', [
            'database_cleanup' => [
                '_token' => $token,
                'internals' => '1',
            ],
        ]);

        $this->assertStatusCode(303, $client);
        $this->assertCount(1, $client->followRedirect()->filter('#cleanup-job-result li'));
        $data = self::getContainer()->get(ConfigurationManager::class)->getList($this->Account)->getData();
        $this->assertSame(123456789, $data->getStartTime());
        $this->assertSame(200, $data->getMaximalHeartRate());
        $this->assertSame(60, $data->getRestingHeartRate());

        $em = self::getContainer()->get('doctrine')->getManager();
        $em->clear();

        $repository = $em->getRepository(Conf::class);
        $this->assertSame('123456789', $repository->findForAccountAndKey($this->Account, 'START_TIME')?->getValue());
        $this->assertSame('111111111', $repository->findForAccountAndKey($otherAccount, 'START_TIME')?->getValue());
        $this->assertSame('200', $repository->findForAccountAndKey($this->Account, 'HF_MAX')?->getValue());
        $this->assertSame('60', $repository->findForAccountAndKey($this->Account, 'HF_REST')?->getValue());
        $this->assertSame('190', $repository->findForAccountAndKey($otherAccount, 'HF_MAX')?->getValue());
        $this->assertSame('55', $repository->findForAccountAndKey($otherAccount, 'HF_REST')?->getValue());
    }

    public function testCleanupRecalculatesLatestPositiveHeartRatesForAuthenticatedAccount(): void
    {
        $otherAccount = $this->getEmptyAccount();
        $em = $this->getEntityManager();
        foreach ([
            [$this->Account, 100, 190, 50],
            [$this->Account, 200, 0, 48],
            [$this->Account, 300, 195, 0],
            [$this->Account, 400, 0, 0],
            [$otherAccount, 500, 210, 70],
        ] as [$account, $time, $maximalHeartRate, $restingHeartRate]) {
            $em->persist(new User()
                ->setAccount($account)
                ->setTime($time)
                ->setPulseMax($maximalHeartRate)
                ->setPulseRest($restingHeartRate));
            $em->flush();
        }

        $updater = self::getContainer()->get(ConfigurationUpdater::class);
        $updater->updateMaximalHeartRate($this->Account, 180);
        $updater->updateRestingHeartRate($this->Account, 60);

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/tools/cleanup');
        $token = $crawler->filter('input[name="database_cleanup[_token]"]')->attr('value');

        $client->request('POST', '/tools/cleanup', [
            'database_cleanup' => [
                '_token' => $token,
                'internals' => '1',
            ],
        ]);

        $this->assertStatusCode(303, $client);
        $this->assertCount(1, $client->followRedirect()->filter('#cleanup-job-result li'));
        $data = self::getContainer()->get(ConfigurationManager::class)->getList($this->Account)->getData();
        $this->assertSame(195, $data->getMaximalHeartRate());
        $this->assertSame(48, $data->getRestingHeartRate());

        $em = self::getContainer()->get('doctrine')->getManager();
        $em->clear();

        $repository = $em->getRepository(Conf::class);
        $this->assertSame('195', $repository->findForAccountAndKey($this->Account, 'HF_MAX')?->getValue());
        $this->assertSame('48', $repository->findForAccountAndKey($this->Account, 'HF_REST')?->getValue());
        $this->assertSame('210', $repository->findForAccountAndKey($otherAccount, 'HF_MAX')?->getValue());
        $this->assertSame('70', $repository->findForAccountAndKey($otherAccount, 'HF_REST')?->getValue());
    }

    public function testGeneralCleanupRecalculatesOnlySelectedValuesForExplicitAccount(): void
    {
        $account = $this->getEmptyAccount();
        $updater = self::getContainer()->get(ConfigurationUpdater::class);
        $configuration = self::getContainer()->get(ConfigurationManager::class);
        $recalculationManager = self::getContainer()->get(RecalculationManager::class);
        $equipmentStatisticsUpdater = self::getContainer()->get(EquipmentStatisticsUpdater::class);
        $heartRateStatisticsUpdater = self::getContainer()->get(HeartRateStatisticsUpdater::class);
        $translator = new FakeTranslator();

        foreach ([$account, $this->Account] as $owner) {
            $updater->updateVO2maxShape($owner, 45.6);
            $updater->updateVO2maxCorrectionFactor($owner, 0.81234);
            $updater->updateMarathonShape($owner, 78);
            $updater->updateMaximalCtl($owner, 0);
            $updater->updateMaximalAtl($owner, 12);
            $updater->updateMaximalTrimp($owner, 90);
        }
        $updater->updateInCategoryConfiguration($account, 'vo2max', 'VO2MAX_MANUAL_CORRECTOR', '1.25');
        $updater->updateInCategoryConfiguration($account, 'vo2max', 'VO2MAX_MANUAL_VALUE', '55');

        $job = new JobGeneral([
            JobGeneral::VO2MAX => true,
        ], $account, $translator, $recalculationManager, $configuration, $equipmentStatisticsUpdater, $heartRateStatisticsUpdater);
        $job->run();

        $this->assertSame([
            'VO<sub>2</sub>max shape has been recalculated. New value: <strong>0.0</strong> (old value: 45.6)',
        ], array_map(strval(...), $job->messages()));
        $this->assertEqualsWithDelta(0.0, $configuration->getList($account)->getData()->getVO2maxShape(), PHP_FLOAT_EPSILON);
        $this->assertSame(78, $configuration->getList($account)->getData()->getMarathonShape());
        $this->assertEqualsWithDelta(0.81234, $configuration->getList($account)->getData()->getVO2maxCorrectionFactor(), PHP_FLOAT_EPSILON);

        $updater->updateVO2maxShape($account, 42.5);

        $job = new JobGeneral([
            JobGeneral::ENDURANCE => true,
        ], $account, $translator, $recalculationManager, $configuration, $equipmentStatisticsUpdater, $heartRateStatisticsUpdater);
        $job->run();

        $this->assertSame([
            'Marathon shape has been recalculated. New value: <strong>0</strong> (old value: 78)',
        ], array_map(strval(...), $job->messages()));
        $this->assertEqualsWithDelta(42.5, $configuration->getList($account)->getData()->getVO2maxShape(), PHP_FLOAT_EPSILON);
        $this->assertSame(0, $configuration->getList($account)->getData()->getMarathonShape());

        $job = new JobGeneral([
            JobGeneral::VO2MAX_CORRECTOR => true,
            JobGeneral::MAX_TRIMP => true,
        ], $account, $translator, $recalculationManager, $configuration, $equipmentStatisticsUpdater, $heartRateStatisticsUpdater);
        $job->run();

        $this->assertSame([
            'VO<sub>2</sub>max corrector has been recalculated. New value: <strong>1.0000</strong> (old value: 0.8123)',
            'Maximal CTL has been recalculated. New value: <strong>1</strong> (old value: 1)',
            'Maximal ATL has been recalculated. New value: <strong>1</strong> (old value: 12)',
            'Maximal TRIMP has been recalculated. New value: <strong>1</strong> (old value: 90)',
        ], array_map(strval(...), $job->messages()));

        $list = $configuration->getList($account);
        $this->assertSame('0', $list->get('data.MAX_CTL'));
        $this->assertSame('0', $list->get('data.MAX_ATL'));
        $this->assertSame('0', $list->get('data.MAX_TRIMP'));
        $this->assertEqualsWithDelta(1.0, $list->getData()->getVO2maxCorrectionFactor(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(1.25, $list->getVO2maxCorrectionFactor(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(55.0, $list->getCurrentVO2maxShape(), PHP_FLOAT_EPSILON);

        $otherData = $configuration->getList($this->Account)->getData();
        $this->assertEqualsWithDelta(45.6, $otherData->getVO2maxShape(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.81234, $otherData->getVO2maxCorrectionFactor(), PHP_FLOAT_EPSILON);
        $this->assertSame(78, $otherData->getMarathonShape());
        $this->assertSame(1, $otherData->getMaximalCtl());
        $this->assertSame(12, $otherData->getMaximalAtl());
        $this->assertSame(90, $otherData->getMaximalTrimp());
    }

    public function testGeneralCleanupWithoutSelectedOptionsHasNoResults(): void
    {
        $account = $this->getEmptyAccount();
        $recalculationManager = self::getContainer()->get(RecalculationManager::class);
        $configuration = self::getContainer()->get(ConfigurationManager::class);
        $equipmentStatisticsUpdater = self::getContainer()->get(EquipmentStatisticsUpdater::class);
        $heartRateStatisticsUpdater = self::getContainer()->get(HeartRateStatisticsUpdater::class);
        $translator = new FakeTranslator();

        $job = new JobGeneral([], $account, $translator, $recalculationManager, $configuration, $equipmentStatisticsUpdater, $heartRateStatisticsUpdater);
        $job->run();
        $this->assertSame([], array_map(strval(...), $job->messages()));
    }

    public function testCleanupJobRejectsAccountWithoutId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Cannot run database cleanup for an account without an ID.');

        new JobGeneral(
            [],
            new Account(1_700_000_000),
            new FakeTranslator(),
            $this->createStub(RecalculationManager::class),
            $this->createStub(ConfigurationManager::class),
            self::getContainer()->get(EquipmentStatisticsUpdater::class),
            self::getContainer()->get(HeartRateStatisticsUpdater::class)
        );
    }

    public function testCleanupAsksForATaskWhenNothingIsSelected(): void
    {
        $client = $this->makeAuthenticatedClient();
        $token = $client->request('GET', '/tools/cleanup')->filter('input[name="database_cleanup[_token]"]')->attr('value');

        $client->request('POST', '/tools/cleanup', [
            'database_cleanup' => [
                '_token' => $token,
            ],
        ]);

        $this->assertStatusCode(303, $client);
        $result = $client->followRedirect();
        $this->assertCount(0, $result->filter('#cleanup-job-result'));
        $this->assertStringContainsString('Please select at least one task.', $result->filter('.flash-messages')->text());
    }

    public function testCleanupInAnOverlayAnswersWithTheResults(): void
    {
        $client = $this->makeAuthenticatedClient();
        $token = $client->xmlHttpRequest('GET', '/tools/cleanup')->filter('input[name="database_cleanup[_token]"]')->attr('value');

        $result = $client->xmlHttpRequest('POST', '/tools/cleanup', [
            'database_cleanup' => [
                '_token' => $token,
                'endurance' => '1',
                'activityTrimp' => '1',
            ],
        ]);

        $this->assertStatusCode(200, $client);
        $messages = $result->filter('#cleanup-job-result li');
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('Marathon shape', $messages->last()->text());
    }

    #[DataProvider('provideToolsWithRequiredSelection')]
    public function testToolsReportAProblemWhenNoValueIsSelected(string $path, string $formName): void
    {
        $client = $this->makeAuthenticatedClient();
        $page = $client->request('GET', $path);
        $client->request('POST', $path, [
            $formName => [
                '_token' => $page->filter('input[name="' . $formName . '[_token]"]')->attr('value'),
                'dateFrom' => '2024-01-01',
                'dateTo' => '2024-12-31',
                'sport' => [$this->findOptionValueByText($page->filter('#' . $formName . '_sport option'), 'Running')],
            ],
        ]);

        $this->assertStatusCode(200, $client);
        $this->assertSame([
            'status' => 'There was a problem.',
        ], $this->decodeJsonResponse($client));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideToolsWithRequiredSelection(): iterable
    {
        yield 'anova' => ['/tools/anova', 'anova'];
        yield 'trend analysis' => ['/tools/trend-analysis', 'trend_analysis'];
    }
}
