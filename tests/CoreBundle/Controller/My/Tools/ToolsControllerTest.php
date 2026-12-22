<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller\My\Tools;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup\EquipmentStatisticsUpdater;
use Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup\JobGeneral;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Conf;
use Runalyze\Bundle\CoreBundle\Entity\Equipment;
use Runalyze\Bundle\CoreBundle\Entity\EquipmentType;
use Runalyze\Bundle\CoreBundle\Entity\Raceresult;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Entity\Type;
use Runalyze\Bundle\CoreBundle\Entity\User;
use Runalyze\Bundle\CoreBundle\Message\PosterGenerationMessage;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationUpdater;
use Runalyze\Bundle\CoreBundle\Services\HeartRateStatisticsUpdater;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\RecalculationManager;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Process\Process;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class ToolsControllerTest extends AbstractFixturesAwareWebTestCase
{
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

    protected function getTransportFromClientKernel(KernelBrowser $client): InMemoryTransport
    {
        $container = $client->getKernel()
            ->getContainer();

        if ($container->has('test.service_container')) {
            $container = $container->get('test.service_container');
        }

        $transport = $container->get('messenger.transport.poster');
        $this->assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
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

    public function testOverviewActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/my/tools');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testOverviewActionIsAccessibleForLoggedInUser(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/my/tools');

        $this->assertStatusCode(200, $client);
    }

    public function testTableGeneralPaceActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/my/tools/tables/general-pace');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testTableGeneralPaceActionIsAccessibleForLoggedInUser(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/my/tools/tables/general-pace');

        $this->assertStatusCode(200, $client);
    }

    public function testTableVo2maxRaceResultActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/my/tools/tables/vo2max');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testTableVo2maxRaceResultActionIsAccessibleForLoggedInUser(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/my/tools/tables/vo2max');

        $this->assertStatusCode(200, $client);
    }

    public function testTableVo2maxRaceResultActionIsAlsoReachableViaShortRoute(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/my/tools/tables');

        $this->assertStatusCode(200, $client);
    }

    public function testTableVo2maxPaceActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/my/tools/tables/vo2max-pace');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testTableVo2maxPaceActionIsAccessibleForLoggedInUser(): void
    {
        $this->getDefaultAccountsRunningSport()->setSpeed(PaceEnum::MILES_PER_HOUR);
        $this->getEntityManager()->flush();
        $client = $this->makeAuthenticatedClient();
        $page = $client->request('GET', '/my/tools/tables/vo2max-pace');

        $this->assertStatusCode(200, $client);
        $this->assertStringContainsString('All paces are in mph.', $page->filter('p.info')->text());
    }

    public function testVo2maxPaceTableIgnoresAnotherAccountsConfiguredSport(): void
    {
        $sport = new Sport()
            ->setAccount($this->getEmptyAccount())
            ->setSpeed(PaceEnum::MILES_PER_HOUR);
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
        $page = $client->request('GET', '/my/tools/tables/vo2max-pace');

        $this->assertStatusCode(200, $client);
        $this->assertStringContainsString('All paces are in km/h.', $page->filter('p.info')->text());
    }

    public function testAnovaActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/my/tools/anova');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testAnovaActionIsAccessibleForLoggedInUser(): void
    {
        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/my/tools/anova');

        $this->assertStatusCode(200, $client);
        $this->assertCount(2, $crawler->filter('#anova_dateSelect option[value]'));
    }

    public function testAnovaActionReturnsResultsForValidSubmission(): void
    {
        $sport = $this->getDefaultAccountsRunningSport();

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/my/tools/anova');

        $token = $crawler->filter('input[name="anova[_token]"]')
            ->attr('value');
        $sportOptionValue = $crawler->filter('#anova_sport option[data-id="' . $sport->getId() . '"]')->attr('value');
        $groupByValue = $crawler->filter('#anova_valueToGroupBy option')
            ->first()
            ->attr('value');
        $lookAtValue = $crawler->filter('#anova_valueToLookAt option')
            ->first()
            ->attr('value');

        $client->request('POST', '/my/tools/anova', [
            'anova' => [
                '_token' => $token,
                'dateFrom' => '01.01.2020',
                'dateTo' => '31.12.2026',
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
            $page = $client->request('GET', '/my/tools/anova');
            $client->request('POST', '/my/tools/anova', [
                'anova' => [
                    '_token' => $page->filter('input[name="anova[_token]"]')->attr('value'),
                    'dateFrom' => '01.01.2024',
                    'dateTo' => '31.12.2024',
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
        $client->request('POST', '/my/tools/anova', [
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
        $client->request('GET', '/my/tools/trend-analysis');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testTrendAnalysisActionIsAccessibleForLoggedInUser(): void
    {
        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/my/tools/trend-analysis');

        $this->assertStatusCode(200, $client);
        $this->assertCount(2, $crawler->filter('#trend_analysis_dateSelect option[value]'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function periodSelectors(): iterable
    {
        yield 'ANOVA' => ['anova', 'anova_dateSelect'];
        yield 'trend analysis' => ['trend-analysis', 'trend_analysis_dateSelect'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('periodSelectors')]
    public function testPeriodSelectorOffersYearsAndEntirePeriodForActivityHistory(string $route, string $selector): void
    {
        $year = (int) date('Y') - 2;
        $activity = $this->getActivityForDefaultAccount(new DateTimeImmutable($year . '-06-15 12:00')->getTimestamp());
        $this->getEntityManager()->persist($activity);
        $this->getEntityManager()->flush();
        self::getContainer()->get(ConfigurationUpdater::class)->updateStartTime($this->Account, $activity->getTime());

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/my/tools/' . $route);

        $this->assertStatusCode(200, $client);
        $options = $crawler->filter('#' . $selector . ' option[value]')->extract(['value']);
        $this->assertCount(6, $options);
        $this->assertSame([
            '01.01.' . ($year + 2) . '-31.12.' . ($year + 2),
            '01.01.' . ($year + 1) . '-31.12.' . ($year + 1),
            '01.01.' . $year . '-31.12.' . $year,
            '15.06.' . $year . '-' . date('d.m.Y'),
        ], array_slice($options, 2));
    }

    public function testTrendAnalysisActionReturnsResultsForValidSubmission(): void
    {
        $sport = $this->getDefaultAccountsRunningSport();

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/my/tools/trend-analysis');

        $token = $crawler->filter('input[name="trend_analysis[_token]"]')
            ->attr('value');
        $sportOptionValue = $crawler->filter('#trend_analysis_sport option[data-id="' . $sport->getId() . '"]')->attr('value');
        $lookAtValue = $crawler->filter('#trend_analysis_valueToLookAt option')
            ->first()
            ->attr('value');

        $client->request('POST', '/my/tools/trend-analysis', [
            'trend_analysis' => [
                '_token' => $token,
                'dateFrom' => '01.01.2020',
                'dateTo' => '31.12.2026',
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

    public function testTrendAnalysisActionReturnsProblemJsonForInvalidSubmission(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('POST', '/my/tools/trend-analysis', [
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
        $client->request('GET', '/my/tools/poster');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testPosterActionIsAccessibleForLoggedInUser(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/my/tools/poster');

        $this->assertStatusCode(200, $client);
    }

    public function testPosterFormPreselectsHeatmapAndPreviousYear(): void
    {
        $previousYear = (int) date('Y') - 1;
        $this->insertActivityForSportAndYear($this->getDefaultAccountsRunningSport(), $previousYear);
        $this->insertActivityForSportAndYear($this->getDefaultAccountsRunningSport(), $previousYear);

        $crawler = $this->makeAuthenticatedClient()->request('GET', '/my/tools/poster');

        $this->assertSame(['heatmap'], $crawler->filter('#poster_postertype option[selected]')->extract(['value']));
        $this->assertSame((string) $previousYear, $crawler->filter('#poster_year option[selected]')->text());
    }

    public function testPosterActionQueuesGenerationForValidSubmissionWithEnoughActivities(): void
    {
        $runningSport = $this->getDefaultAccountsRunningSport();
        $year = (int) date('Y') - 2;

        $this->insertActivityForSportAndYear($runningSport, $year);
        $this->insertActivityForSportAndYear($runningSport, $year);

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/my/tools/poster');

        $token = $crawler->filter('input[name="poster[_token]"]')
            ->attr('value');
        $this->assertNotNull($token);
        $sportOptionValue = $this->findOptionValueByText($crawler->filter('#poster_sport option'), $runningSport->getName());
        $yearOptionValue = $this->findOptionValueByText($crawler->filter('#poster_year option'), (string) $year);

        $client->request('POST', '/my/tools/poster', $this->posterFormData($token, $yearOptionValue, $sportOptionValue));

        $this->assertStatusCode(200, $client);

        $envelopes = $this->getTransportFromClientKernel($client)
            ->getSent();

        $this->assertNotEmpty($envelopes, 'Expected a poster generation message to have been dispatched.');

        $message = array_last($envelopes)->getMessage();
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
        $crawler = $client->request('GET', '/my/tools/poster');
        $token = $crawler->filter('input[name="poster[_token]"]')->attr('value');
        $this->assertNotNull($token);
        $sportOptionValue = $this->findOptionValueByText($crawler->filter('#poster_sport option'), $runningSport->getName());
        $yearOptionValue = $this->findOptionValueByText($crawler->filter('#poster_year option'), (string) $year);

        $client->request('POST', '/my/tools/poster', $this->posterFormData($token, $yearOptionValue, 'invalid'));
        $this->assertStatusCode(200, $client);
        $this->assertCount(0, $this->getTransportFromClientKernel($client)->getSent());

        foreach ([
            'postertype' => [],
            'size' => '',
            'title' => 'Twelve chars',
            'trackColor' => 'invalid',
        ] as $field => $value) {
            $data = $this->posterFormData($token, $yearOptionValue, $sportOptionValue);
            $data['poster'][$field] = $value;
            $client->request('POST', '/my/tools/poster', $data);
            $this->assertStatusCode(200, $client);
            $this->assertCount(0, $this->getTransportFromClientKernel($client)->getSent());
        }

        for ($attempt = 0; $attempt < 10; ++$attempt) {
            $client->request('POST', '/my/tools/poster', $this->posterFormData($token, $yearOptionValue, $sportOptionValue));
            $this->assertStatusCode(200, $client);
            $this->assertCount(1, $this->getTransportFromClientKernel($client)->getSent());
        }

        $client->setServerParameter('REMOTE_ADDR', '198.51.100.51');
        $client->request('GET', '/my/tools/poster');
        $this->assertStatusCode(200, $client);
        $client->request('POST', '/my/tools/poster', $this->posterFormData($token, $yearOptionValue, $sportOptionValue));
        $this->assertStatusCode(429, $client);
        $retryAfter = $client->getResponse()->headers->get('Retry-After');
        $this->assertNotNull($retryAfter);
        $this->assertStringEndsWith(' GMT', $retryAfter);
        $this->assertGreaterThan(time(), strtotime($retryAfter));
        $this->assertCount(0, $this->getTransportFromClientKernel($client)->getSent());
    }

    public function testPosterActionShowsFlashErrorWhenNotEnoughActivitiesForChosenSport(): void
    {
        $runningSport = $this->getDefaultAccountsRunningSport();
        $cyclingSport = $this->getDefaultAccountsCyclingSport();
        $year = (int) date('Y') - 3;

        $this->insertActivityForSportAndYear($runningSport, $year);
        $this->insertActivityForSportAndYear($cyclingSport, $year);

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/my/tools/poster');

        $token = $crawler->filter('input[name="poster[_token]"]')
            ->attr('value');
        $this->assertNotNull($token);
        $sportOptionValue = $this->findOptionValueByText($crawler->filter('#poster_sport option'), $runningSport->getName());
        $yearOptionValue = $this->findOptionValueByText($crawler->filter('#poster_year option'), (string) $year);

        $transport = $this->getTransportFromClientKernel($client);
        $envelopesBefore = count($transport->getSent());

        $client->request('POST', '/my/tools/poster', $this->posterFormData($token, $yearOptionValue, $sportOptionValue));

        $this->assertStatusCode(200, $client);
        $this->assertCount(
            $envelopesBefore,
            $transport->getSent(),
            'Expected no poster generation message to have been dispatched when there are not enough activities.'
        );
    }

    public function testPosterActionShowsNoPostersMessageWhenListIsEmpty(): void
    {
        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/my/tools/poster');

        $this->assertStatusCode(200, $client);
        $this->assertStringContainsString('no posters so far', $crawler->filter('.panel-content')->last()->text());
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
            $crawler = $client->request('GET', '/my/tools/poster');

            $this->assertStatusCode(200, $client);
            $this->assertStringContainsString($residualFilename, $crawler->filter('.panel-content')->last()->text());
        } finally {
            $filesystem->remove($posterPath . $internalFilename);
        }
    }

    public function testPosterDownloadActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/my/tools/poster/does-not-exist.png');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testPosterDownloadActionThrowsNotFoundForMissingFile(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/my/tools/poster/does-not-exist.png');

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
            $client->request('GET', '/my/tools/poster/' . $residualFilename);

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
            $client->request('GET', '/my/tools/poster/' . $residualFilename);

            $this->assertStatusCode(404, $client);
        } finally {
            $filesystem->remove($posterPath . $internalFilename);
        }
    }

    public function testVo2maxAnalysisActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/my/tools/vo2max-analysis');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testVo2maxAnalysisActionRendersEmptyResultsForAccountWithoutRaceResults(): void
    {
        $client = $this->makeAuthenticatedClient();
        $page = $client->request('GET', '/my/tools/vo2max-analysis');

        $this->assertStatusCode(200, $client);
        $this->assertCount(1, $page->filter('template[data-runalyze-command="set-overlay-big-size"]'));
        $this->assertSame(
            ['germandate', 'distance'],
            $page->filter('#vo2maxAnalysisTable th[data-sorter]')->extract(['data-sorter'])
        );

        $fragment = $client->xmlHttpRequest('GET', '/my/tools/vo2max-analysis');

        $this->assertStatusCode(200, $client);
        $this->assertCount(1, $fragment->filter('template[data-runalyze-command="set-overlay-big-size"]'));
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
        $page = $client->request('GET', '/my/tools/vo2max-analysis');

        $this->assertStatusCode(200, $client);
        $rows = $page->filter('#vo2maxAnalysisTable tbody tr');
        $this->assertCount(1, $rows);
        $this->assertSame('Own race', $rows->filter('td')->eq(1)->text());
        $this->assertSame('160', $rows->filter('td')->eq(5)->text());
    }

    public function testCleanupActionRequiresAuthentication(): void
    {
        $client = $this->makeClient();
        $client->request('GET', '/my/tools/cleanup');

        $this->isSuccessful($client->getResponse(), false);
    }

    public function testCleanupActionIsAccessibleForLoggedInUser(): void
    {
        $client = $this->makeAuthenticatedClient();
        $page = $client->request('GET', '/my/tools/cleanup');

        $this->assertStatusCode(200, $client);
        $form = $page->filter('form[data-runalyze-database-cleanup]');
        $this->assertCount(1, $form);
        $this->assertCount(1, $form->filter('input[name="database_cleanup[mode]"][value="general"][checked]'));
        $this->assertCount(7, $form->filter('[data-radio="general"] input[type="checkbox"]'));
        $this->assertCount(4, $form->filter('[data-radio="loop"] input[type="checkbox"]'));
        $this->assertCount(1, $form->filter('input[type="submit"]'));
        $this->assertStringNotContainsString('function updateCheckboxes()', (string) $client->getResponse()->getContent());

        $fragment = $client->xmlHttpRequest('GET', '/my/tools/cleanup');

        $this->assertStatusCode(200, $client);
        $this->assertCount(1, $fragment->filter('form[data-runalyze-database-cleanup]'));
    }

    #[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
    public function testCleanupDoesNotInitializeLegacyFrontend(): void
    {
        $script = <<<'PHP_WRAP'
        use App\Kernel;
        use PHPUnit\Framework\Assert;
        use Runalyze\Bundle\CoreBundle\Entity\Account;
        use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
        use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
        use Symfony\Component\Dotenv\Dotenv;
        
        require 'vendor/autoload.php';
        new Dotenv()->bootEnv('.env');
        
        $assertCold = static function (): void {
            Assert::assertFalse(defined('RUNALYZE'));
            Assert::assertFalse(defined('FRONTEND_PATH'));
            Assert::assertFalse(defined('PREFIX'));
        };
        
        $assertCold();
        $kernel = new Kernel('test', true);
        $kernel->boot();
        
        try {
            $container = $kernel->getContainer()->get('test.service_container');
            $account = $container->get('doctrine')->getRepository(Account::class)->find((int) $argv[1]);
            Assert::assertInstanceOf(Account::class, $account);
            $accountId = (int) $account->getId();
            $otherAccountId = (int) $argv[2];
            $cache = $container->get(LegacyCache::class);
            $keyword = uniqid('cleanup-cold-', true);
            $cache->set($keyword, 'current', 3600, $accountId);
            $cache->set($keyword, 'other', 3600, $otherAccountId);
            $cache->set($keyword, 'shared', 3600);
        
            try {
                $client = $container->get('test.client');
                $client->disableReboot();
                $client->catchExceptions(false);
                $client->loginUser($account, 'default');
                $assertCold();
        
                $page = $client->request('GET', '/my/tools/cleanup');
                Assert::assertSame(200, $client->getResponse()->getStatusCode());
                $token = (string) $page->filter('input[name="database_cleanup[_token]"]')->attr('value');
                Assert::assertNotSame('', $token);
                $assertCold();
        
                $page = $client->request('POST', '/my/tools/cleanup', [
                    'database_cleanup' => [
                        '_token' => $token,
                        'mode' => 'general',
                        'internals' => '1',
                        'vo2maxCorrector' => '1',
                        'vo2max' => '1',
                        'endurance' => '1',
                        'trimp' => '1',
                        'cacheclean' => '1',
                    ],
                ]);
                Assert::assertSame(200, $client->getResponse()->getStatusCode());
                Assert::assertCount(8, $page->filter('#cleanup-job-result p.okay'));
                Assert::assertNull($cache->get($keyword, $accountId));
                Assert::assertSame('other', $cache->get($keyword, $otherAccountId));
                Assert::assertSame('shared', $cache->get($keyword));
                $assertCold();
        
                $cache->set($keyword, 'new-current', 3600, $accountId);
                $page = $client->request('POST', '/my/tools/cleanup', [
                    'database_cleanup' => [
                        '_token' => $token,
                        'mode' => 'loop',
                    ],
                ]);
                Assert::assertSame(200, $client->getResponse()->getStatusCode());
                Assert::assertCount(0, $page->filter('#cleanup-job-result p.okay'));
                Assert::assertSame('new-current', $cache->get($keyword, $accountId));
                $assertCold();

                $connection = $container->get('doctrine')->getConnection('unittest');
                $runningSport = $container->get(ConfigurationManager::class)->getList($account)->getGeneral()->getRunningSport();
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

                    $page = $client->request('POST', '/my/tools/cleanup', [
                        'database_cleanup' => [
                            '_token' => $token,
                            'mode' => 'loop',
                            'activityElevation' => '1',
                            'activityElevationOverwrite' => '1',
                            'activityVO2max' => '1',
                            'activityTrimp' => '1',
                        ],
                    ]);
                    Assert::assertSame(200, $client->getResponse()->getStatusCode());
                    Assert::assertCount(2, $page->filter('#cleanup-job-result p.okay'));

                    $route = $connection->fetchNumeric('SELECT elevation, elevation_up, elevation_down FROM runalyze_route WHERE id = ?', [$routes[$accountId]]);
                    Assert::assertIsArray($route);
                    Assert::assertSame([25, 25, 25], array_map(intval(...), $route));

                    $activity = $connection->fetchAssociative('SELECT elevation, vo2max, vo2max_by_time, vo2max_with_elevation, trimp FROM runalyze_training WHERE id = ?', [$activities[$accountId]]);
                    Assert::assertIsArray($activity);
                    Assert::assertSame(25, (int) $activity['elevation']);
                    Assert::assertGreaterThan(0, (float) $activity['vo2max']);
                    Assert::assertGreaterThan(0, (float) $activity['vo2max_by_time']);
                    Assert::assertGreaterThan(0, (float) $activity['vo2max_with_elevation']);
                    Assert::assertGreaterThan(17, (int) $activity['trimp']);

                    $foreignRoute = $connection->fetchNumeric('SELECT elevation, elevation_up, elevation_down FROM runalyze_route WHERE id = ?', [$routes[$otherAccountId]]);
                    Assert::assertIsArray($foreignRoute);
                    Assert::assertSame([999, 999, 999], array_map(intval(...), $foreignRoute));

                    $foreignActivity = $connection->fetchNumeric('SELECT elevation, vo2max, vo2max_by_time, vo2max_with_elevation, trimp FROM runalyze_training WHERE id = ?', [$activities[$otherAccountId]]);
                    Assert::assertIsArray($foreignActivity);
                    Assert::assertSame([999, 0, 0, 0, 17], array_map(intval(...), $foreignActivity));
                    Assert::assertNull($cache->get($keyword, $accountId));
                    Assert::assertSame('other', $cache->get($keyword, $otherAccountId));
                    Assert::assertSame('shared', $cache->get($keyword));
                    $assertCold();
                } finally {
                    $connection->rollBack();
                }
            } finally {
                $cache->delete($keyword, $accountId);
                $cache->delete($keyword, $otherAccountId);
                $cache->delete($keyword);
            }
        } finally {
            $kernel->shutdown();
        }
        
        echo 'Cleanup without legacy bootstrap passed.';
        PHP_WRAP;

        $process = new Process([
            PHP_BINARY,
            '-d',
            'display_errors=stderr',
            '-r',
            $script,
            (string) $this->Account->getId(),
            (string) $this->getEmptyAccount()->getId(),
        ], dirname(__DIR__, 5), [
            'APP_ENV' => 'test',
            'APP_DEBUG' => '1',
            'TEST_SQLITE_PATH' => (string) $this->getEntityManager()->getConnection()->getParams()['path'],
            'XDEBUG_MODE' => 'off',
        ]);
        $process->mustRun();
        $this->assertSame('Cleanup without legacy bootstrap passed.', $process->getOutput());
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
        $crawler = $client->request('GET', '/my/tools/cleanup');
        $token = $crawler->filter('input[name="database_cleanup[_token]"]')->attr('value');

        $crawler = $client->request('POST', '/my/tools/cleanup', [
            'database_cleanup' => [
                '_token' => $token,
                'mode' => 'general',
                'internals' => '1',
            ],
        ]);

        $this->assertStatusCode(200, $client);
        $this->assertCount(1, $crawler->filter('#cleanup-job-result p.okay'));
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
        $crawler = $client->request('GET', '/my/tools/cleanup');
        $token = $crawler->filter('input[name="database_cleanup[_token]"]')->attr('value');

        $crawler = $client->request('POST', '/my/tools/cleanup', [
            'database_cleanup' => [
                '_token' => $token,
                'mode' => 'general',
                'internals' => '1',
            ],
        ]);

        $this->assertStatusCode(200, $client);
        $this->assertCount(1, $crawler->filter('#cleanup-job-result p.okay'));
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
        $legacyCache = self::getContainer()->get(LegacyCache::class);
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
        ], $account, $translator, $recalculationManager, $configuration, $equipmentStatisticsUpdater, $heartRateStatisticsUpdater, $legacyCache);
        $job->run();

        $this->assertSame([
            'VO<sub>2</sub>max shape has been recalculated. New value: <strong>0.0</strong> (old value: 45.6)',
        ], $job->messages());
        $this->assertEqualsWithDelta(0.0, $configuration->getList($account)->getData()->getVO2maxShape(), PHP_FLOAT_EPSILON);
        $this->assertSame(78, $configuration->getList($account)->getData()->getMarathonShape());
        $this->assertEqualsWithDelta(0.81234, $configuration->getList($account)->getData()->getVO2maxCorrectionFactor(), PHP_FLOAT_EPSILON);

        $updater->updateVO2maxShape($account, 42.5);

        $job = new JobGeneral([
            JobGeneral::ENDURANCE => true,
        ], $account, $translator, $recalculationManager, $configuration, $equipmentStatisticsUpdater, $heartRateStatisticsUpdater, $legacyCache);
        $job->run();

        $this->assertSame([
            'Marathon shape has been recalculated. New value: <strong>0</strong> (old value: 78)',
        ], $job->messages());
        $this->assertEqualsWithDelta(42.5, $configuration->getList($account)->getData()->getVO2maxShape(), PHP_FLOAT_EPSILON);
        $this->assertSame(0, $configuration->getList($account)->getData()->getMarathonShape());

        $job = new JobGeneral([
            JobGeneral::VO2MAX_CORRECTOR => true,
            JobGeneral::MAX_TRIMP => true,
        ], $account, $translator, $recalculationManager, $configuration, $equipmentStatisticsUpdater, $heartRateStatisticsUpdater, $legacyCache);
        $job->run();

        $this->assertSame([
            'VO<sub>2</sub>max corrector has been recalculated. New value: <strong>1.0000</strong> (old value: 0.8123)',
            'Maximal CTL has been recalculated. New value: <strong>1</strong> (old value: 1)',
            'Maximal ATL has been recalculated. New value: <strong>1</strong> (old value: 12)',
            'Maximal TRIMP has been recalculated. New value: <strong>1</strong> (old value: 90)',
        ], $job->messages());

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

    public function testGeneralCleanupInvalidatesTheExplicitAccountOnlyWhenRequested(): void
    {
        $account = $this->getEmptyAccount();
        $cache = $this->createMock(LegacyCache::class);
        $cache->expects($this->once())->method('clearAccount')->with($account->getId());

        $recalculationManager = self::getContainer()->get(RecalculationManager::class);
        $configuration = self::getContainer()->get(ConfigurationManager::class);
        $equipmentStatisticsUpdater = self::getContainer()->get(EquipmentStatisticsUpdater::class);
        $heartRateStatisticsUpdater = self::getContainer()->get(HeartRateStatisticsUpdater::class);
        $translator = new FakeTranslator();

        $job = new JobGeneral([], $account, $translator, $recalculationManager, $configuration, $equipmentStatisticsUpdater, $heartRateStatisticsUpdater, $cache);
        $job->run();
        $this->assertSame([], $job->messages());

        $job = new JobGeneral([
            JobGeneral::CACHECLEAN => true,
        ], $account, $translator, $recalculationManager, $configuration, $equipmentStatisticsUpdater, $heartRateStatisticsUpdater, $cache);
        $job->run();
        $this->assertSame(['Your personal cache has been cleared.'], $job->messages());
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
            self::getContainer()->get(HeartRateStatisticsUpdater::class),
            $this->createStub(LegacyCache::class)
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function cleanupModes(): iterable
    {
        yield 'general mode' => ['general'];
        yield 'loop mode' => ['loop'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('cleanupModes')]
    public function testCleanupActionRendersResultsForModeWithNoOptionsSelected(string $mode): void
    {
        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/my/tools/cleanup');

        $token = $crawler->filter('input[name="database_cleanup[_token]"]')
            ->attr('value');

        $result = $client->request('POST', '/my/tools/cleanup', [
            'database_cleanup' => [
                '_token' => $token,
                'mode' => $mode,
            ],
        ]);

        $this->assertStatusCode(200, $client);
        $this->assertCount(1, $result->filter('#cleanup-job-result .progress-bar[style="width: 100%;"]'));
        $this->assertStringNotContainsString('$("#cleanup-job-result")', (string) $client->getResponse()->getContent());
    }

    #[DataProvider('provideToolsWithRequiredSelection')]
    public function testToolsReportAProblemWhenNoValueIsSelected(string $path, string $formName): void
    {
        $client = $this->makeAuthenticatedClient();
        $page = $client->request('GET', $path);
        $client->request('POST', $path, [
            $formName => [
                '_token' => $page->filter('input[name="' . $formName . '[_token]"]')->attr('value'),
                'dateFrom' => '01.01.2024',
                'dateTo' => '31.12.2024',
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
        yield 'anova' => ['/my/tools/anova', 'anova'];
        yield 'trend analysis' => ['/my/tools/trend-analysis', 'trend_analysis'];
    }
}
