<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Component\Account\Gender;
use App\Component\Account\TimezoneIds;
use App\Component\Activity\Weather\WeatherCondition;
use App\Component\Activity\Weather\WeatherSource;
use App\Component\Configuration\Parameter\ActivityRoutePrivacy;
use App\Component\Configuration\Parameter\TemperatureUnit;
use App\Component\Dataset\DatasetKey;
use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\Conf;
use App\Entity\Raceresult;
use App\Entity\Route;
use App\Entity\Training;
use App\Entity\Type;
use App\Repository\TrainingRepository;
use App\Services\Configuration\ConfigurationUpdater;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\AgeGrade\Lookup;
use Runalyze\AgeGrade\Table\MaleTable;
use Runalyze\AgeGrade\Table\MaleTrackTable;
use Symfony\Component\DomCrawler\Crawler;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class SharedControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    private string $databasePrefix;

    protected function setUp(): void
    {
        parent::setUp();

        $this->databasePrefix = (string) self::getContainer()->getParameter('database_prefix.unittest');

        $this->Account = $this->registerUniqueAccount();

        ob_start();
    }

    protected function tearDown(): void
    {
        gc_collect_cycles();

        ob_end_clean();

        parent::tearDown();
    }

    private function getTrainingRepository(): TrainingRepository
    {
        return $this->getEntityManager()
            ->getRepository(Training::class);
    }

    private function createTrainingForAccount(Account $account, bool $isPublic): Training
    {
        $activity = new Training()
            ->setAccount($account)
            ->setSport($this->findSportOf($account, InternalSport::Running))
            ->setTime(time())
            ->setS(1800.0)
            ->setPublic($isPublic);

        $this->getTrainingRepository()
            ->save($activity);

        return $activity;
    }

    private function encodeActivityHash(int $activityId): string
    {
        return base_convert((string) $activityId, 10, 35);
    }

    private function request(string $method, string $uri): void
    {
        $this->Client->request($method, $uri);
    }

    private function insertPublicActivity(Connection $db, Training $activity): void
    {
        $sport = $activity->getSport();
        $db->insert($this->databasePrefix . 'account', [
            'id' => $this->Account->getId(),
            'username' => $this->Account->getUsername(),
            'mail' => $this->Account->getMail(),
        ]);
        $db->insert($this->databasePrefix . 'sport', [
            'id' => $sport->getId(),
            'accountid' => $this->Account->getId(),
            'name' => $sport->getName(),
            'internal_sport_id' => $sport->getInternalSportId(),
        ]);
        $db->insert($this->databasePrefix . 'training', [
            'id' => $activity->getId(),
            'accountid' => $this->Account->getId(),
            'sportid' => $sport->getId(),
            'time' => $activity->getTime(),
            's' => $activity->getS(),
            'distance' => $activity->getDistance(),
            'is_public' => 1,
        ]);
    }

    private function requestAsVisitor(string $uri, ?string $processTimezone = null): Crawler
    {
        $visitor = self::getContainer()->get('test.client');
        $visitor->disableReboot();

        $previousTimezone = date_default_timezone_get();
        date_default_timezone_set($processTimezone ?? $previousTimezone);

        try {
            $timezone = date_default_timezone_get();
            $page = $visitor->request('GET', $uri);

            $this->assertStatusCode(200, $visitor);
            $this->assertSame($timezone, date_default_timezone_get());
        } finally {
            date_default_timezone_set($previousTimezone);
        }

        return $page;
    }

    public function testSharedTrainingActionRendersInvalidPageForAHashDecodingToActivityIdZero(): void
    {
        $this->request('GET', '/shared/0');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(
            'no activity found',
            strtolower((string) $this->Client->getResponse()->getContent())
        );
    }

    public function testSharedTrainingActionRendersInvalidPageForAnUnknownActivityId(): void
    {
        $this->request('GET', '/shared/' . $this->encodeActivityHash(999999999));

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(
            'no activity found',
            strtolower((string) $this->Client->getResponse()->getContent())
        );
    }

    public function testSharedTrainingActionRendersInvalidPageForAPrivateActivity(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, isPublic: false);

        $this->request('GET', '/shared/' . $this->encodeActivityHash($this->idOf($activity)));

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(
            'no activity found',
            strtolower((string) $this->Client->getResponse()->getContent())
        );
    }

    public function testSharedTrainingActionIsReachableWithoutBeingLoggedIn(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, isPublic: false);

        $this->request('GET', '/shared/' . $this->encodeActivityHash($this->idOf($activity)));

        $this->isSuccessful($this->Client->getResponse(), true);
    }

    #[DataProvider('publicActivityUrls')]
    public function testPublicActivityUsesItsOwnerAndCanonicalUrl(string $basePath, string $legacySuffix): void
    {
        $this->Account->setGender(Gender::Male)->setBirthyear(1970)->setTimezone(TimezoneIds::idOf('America/New_York'));
        $activity = $this->createTrainingForAccount($this->Account, isPublic: true)
            ->setTime(new DateTimeImmutable('2020-01-01 00:15 UTC')->getTimestamp());
        $this->getTrainingRepository()->save($activity);
        $this->getEntityManager()->flush();
        $viewer = $this->getDefaultAccount();
        $hash = $this->encodeActivityHash($this->idOf($activity));
        $expectedAgeGrade = 'Age grade: ' . number_format(100 * new Lookup(new MaleTable(), 50)->getAgeGrade(5.0, 1800)->getPerformance(), 2) . ' %';
        /** @var Connection $db */
        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $db->beginTransaction();
        try {
            $db->executeStatement(
                'INSERT INTO `' . $this->databasePrefix . 'account` (`id`, `username`, `mail`) VALUES (?, ?, ?)',
                [$this->Account->getId(), $this->Account->getUsername(), $this->Account->getMail()]
            );
            $db->executeStatement(
                'INSERT INTO `' . $this->databasePrefix . 'sport` (`id`, `accountid`, `name`, `internal_sport_id`) VALUES (?, ?, ?, ?)',
                [$activity->getSport()->getId(), $this->Account->getId(), 'Owner running', InternalSport::Running->value]
            );
            $db->executeStatement(
                'INSERT INTO `' . $this->databasePrefix . 'training`
                (`id`, `accountid`, `sportid`, `time`, `s`, `distance`, `kcal`, `is_public`, `partner`, `notes`, `title`, `creator`, `creator_details`) VALUES (?, ?, ?, ?, 1800, 5, 200, 1, ?, ?, ?, ?, ?)',
                [$activity->getId(), $this->Account->getId(), $activity->getSport()->getId(), $activity->getTime(), 'Alex & <img src=partner>', '<img src=notes>', '<img src=title>', '<img src=creator>', '<img src=details>']
            );
            $db->executeStatement(
                'INSERT INTO `' . $this->databasePrefix . 'raceresult` (`activity_id`, `accountid`, `official_distance`, `official_time`, `officially_measured`, `name`) VALUES (?, ?, ?, ?, ?, ?)',
                [$activity->getId(), $this->Account->getId(), 5.0, 1800, 1, 'New Year race']
            );
            $db->commit();

            $client = $this->makeAuthenticatedClient();
            $activityUrl = 'https://example.test' . $basePath . '/shared/' . $hash;
            $crawler = $client->request('GET', $activityUrl . $legacySuffix . '?user=' . $viewer->getUsername(), server: [
                'SCRIPT_NAME' => $basePath . '/index.php',
                'SCRIPT_FILENAME' => '/var/www/public/index.php',
            ]);

            $this->assertStatusCode(200, $client);
            $this->assertCount(1, $crawler->filter('[data-runalyze-options][data-runalyze-bootstrap]'));
            $this->assertSame('true', $crawler->filter('[data-runalyze-options]')->attr('data-shared-view'));
            $this->assertStringNotContainsString('document.addEventListener("touchstart"', (string) $client->getResponse()->getContent());
            $this->assertStringNotContainsString('__runalyzeQueueFlush', (string) $client->getResponse()->getContent());
            $this->assertCount(0, $crawler->filter('meta[name="runalyze-panel-write-token"]'));
            $this->assertCount(0, $crawler->filter('meta[name="runalyze-map-layer-url"]'));
            $this->assertCount(0, $crawler->filter('meta[name="runalyze-map-layer-token"]'));
            $this->assertStringContainsString($this->Account->getUsername(), $crawler->filter('title')->text());
            $this->assertStringContainsString('Owner running', (string) $crawler->filter('meta[property="og:title"]')->attr('content'));
            $this->assertSame($activityUrl, $crawler->filter('meta[property="og:url"]')->attr('content'));
            $this->assertCount(1, $crawler->filter('link[rel="stylesheet"][href^="' . $basePath . '/build/ui-"][href$=".css"]'));
            $this->assertCount(0, $crawler->filter('link[href*="runalyze-style.css"]'));
            $this->assertCount(1, $crawler->filter('a[href^="' . $basePath . '/"][href$="/privacy"]'));
            $this->assertCount(1, $crawler->filter('a[href^="' . $basePath . '/"][href$="/terms"]'));
            $athleteUrl = $basePath . '/athlete/' . $this->Account->getUsername();
            $this->assertCount(0, $crawler->filter('a[href$="' . $athleteUrl . '"]'));
            $this->assertStringContainsString('Activity view of ' . $this->Account->getUsername(), $crawler->filter('body > header')->text());
            $this->assertCount(1, $crawler->filter('dl dd')->reduce(
                static fn ($value): bool => $value->text() === 'Alex & <img src=partner>'
            ));
            $this->assertCount(0, $crawler->filter('dl dd a[href*="partner"]'));
            $this->assertCount(0, $crawler->filter('img[src="partner"], img[src="notes"], img[src="title"], img[src="creator"], img[src="details"]'));
            $fitDetails = $crawler->filter('#training-view-tabbed-misc-fitdetails')->text();
            $this->assertStringContainsString('<img src=creator>', $fitDetails);
            $this->assertStringContainsString('<img src=details>', $fitDetails);
            $this->assertStringContainsString('Owner running: <img src=title>', $crawler->filter('h1')->text());
            $this->assertStringContainsString('<img src=notes>', $crawler->filter('#training-view-tabbed-misc-notes')->text());
            $this->assertStringContainsString($expectedAgeGrade, $crawler->text());

            if ($basePath === '') {
                foreach (['America/New_York', 'Pacific/Kiritimati'] as $processTimezone) {
                    $freshPage = $this->requestAsVisitor('/shared/' . $hash, $processTimezone);
                    $this->assertStringContainsString('Owner running', (string) $freshPage->filter('meta[property="og:title"]')->attr('content'));
                    $this->assertCount(1, $freshPage->filter('dl dd')->reduce(
                        static fn ($value): bool => $value->text() === 'Alex & <img src=partner>'
                    ));
                    $this->assertCount(0, $freshPage->filter('meta[name="runalyze-panel-write-token"]'));
                    $this->assertStringContainsString($expectedAgeGrade, $freshPage->text());
                }
                $db->update($this->databasePrefix . 'raceresult', [
                    'official_distance' => 0.1,
                    'official_time' => 12.75,
                ], [
                    'activity_id' => $activity->getId(),
                    'accountid' => $this->Account->getId(),
                ]);
                $freshPage = $this->requestAsVisitor('/shared/' . $hash, 'UTC');
                $shortGrade = new MaleTrackTable()->getAgeGrade(50, 0.1, 12.75);
                $this->assertStringContainsString('Age grade: ' . number_format(100 * $shortGrade->getPerformance(), 2) . ' %', $freshPage->text());
                $db->update($this->databasePrefix . 'raceresult', [
                    'official_distance' => 201.0,
                ], [
                    'activity_id' => $activity->getId(),
                    'accountid' => $this->Account->getId(),
                ]);
                $freshPage = $this->requestAsVisitor('/shared/' . $hash, 'UTC');
                $notes = $freshPage->filter('#training-view-tabbed-misc-notes')->text();
                $this->assertStringContainsString('Official distance', $notes);
                $this->assertStringNotContainsString('Age grade', $notes);
            }
        } finally {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            } else {
                $db->delete($this->databasePrefix . 'raceresult', [
                    'activity_id' => $activity->getId(),
                    'accountid' => $this->Account->getId(),
                ]);
                $db->delete($this->databasePrefix . 'training', [
                    'id' => $activity->getId(),
                    'accountid' => $this->Account->getId(),
                ]);
                $db->delete($this->databasePrefix . 'sport', [
                    'id' => $activity->getSport()->getId(),
                    'accountid' => $this->Account->getId(),
                ]);
                $db->delete($this->databasePrefix . 'account', [
                    'id' => $this->Account->getId(),
                ]);
            }
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function publicActivityUrls(): iterable
    {
        yield 'canonical URL at the web root' => ['', ''];
        yield 'legacy URL with a deployment prefix' => ['/runalyze', '&legacy'];
    }

    public function testPublicActivityEmbedLinksToTheOwnersPublicProfile(): void
    {
        $this->Account->setTimezone(TimezoneIds::idOf('America/New_York'));
        $activity = $this->createTrainingForAccount($this->Account, isPublic: true)
            ->setDistance(5.0)
            ->setTime(new DateTimeImmutable('2010-06-15 00:15 UTC')->getTimestamp())
            ->setElevation(30)
            ->setKcal(250)
            ->setPulseAvg(145)
            ->setPulseMax(162)
            ->setTrimp(40);
        $this->getTrainingRepository()->save($activity);
        $em = $this->getEntityManager();
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('privacy')->setKey('TRAINING_LIST_PUBLIC')->setValue('true'));
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('general')->setKey('DISTANCE_UNIT_SYSTEM')->setValue('imperial'));
        $em->flush();

        /** @var Connection $db */
        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $db->beginTransaction();
        try {
            $this->insertPublicActivity($db, $activity);

            $crawler = $this->Client->request('GET', '/shared/' . $this->encodeActivityHash($this->idOf($activity)) . '?mode=iframe');

            $this->assertStatusCode(200, $this->Client);
            $this->assertWidgetAssets($crawler, false);
            $this->assertCount(1, $crawler->filter('#shared-iframe #training-overview'));
            $this->assertSame('15.06.2010, 00:15', $crawler->filter('#shared-iframe header p')->text());
            $this->assertStringEndsWith(' mi', $crawler->filter('#training-overview dd')->first()->text());
            $this->assertCount(1, $crawler->filter('link[rel="stylesheet"][href^="/build/ui-"][href$=".css"]'));
            $this->assertCount(0, $crawler->filter('link[href*="runalyze-style.css"]'));
            $this->assertCount(0, $crawler->filter('[data-runalyze-map]'));
            $this->assertSame(
                'http://localhost/athlete/' . $this->Account->getUsername(),
                $crawler->filter('#shared-iframe header a')->attr('href')
            );

            $freshPage = $this->requestAsVisitor('/shared/' . $this->encodeActivityHash($this->idOf($activity)) . '?mode=iframe');
            $this->assertCount(1, $freshPage->filter('#shared-iframe #training-overview'));
            $this->assertSame('15.06.2010, 00:15', $freshPage->filter('#shared-iframe header p')->text());
            $this->assertStringEndsWith(' mi', $freshPage->filter('#training-overview dd')->first()->text());
            $this->assertSame(
                'http://localhost/athlete/' . $this->Account->getUsername(),
                $freshPage->filter('#shared-iframe header a')->attr('href')
            );
        } finally {
            $db->rollBack();
        }
    }

    private function assertWidgetAssets(Crawler $page, bool $hasMap): void
    {
        $this->assertCount(0, $page->filter('[data-runalyze-bootstrap], [data-runalyze-request-progress]'));
        if (! $hasMap) {
            $this->assertCount(0, $page->filter('[data-runalyze-options], script[src], link[rel="modulepreload"]'));

            return;
        }

        $this->assertCount(1, $page->filter('script[type="module"][src^="/build/widget-"]'));
        $this->assertCount(1, $page->filter('script[src]'));
        $this->assertCount(1, $page->filter('[data-runalyze-options][data-shared-view="true"]'));
    }

    #[DataProvider('iframeMapPrivacyModes')]
    public function testPublicActivityEmbedOnlyIncludesRouteWhenAllowed(string $privacy, bool $visible, bool $race = false): void
    {
        $activity = $this->createTrainingForAccount($this->Account, isPublic: true);
        $route = new Route()->setGeohashes(['u0v90mey4wr9', 'u0v90rp9092c', 'u0v90xh7kdtg']);
        $activity->setRoute($route)->setDistance(2.0)->setKcal(200)->setTrimp(null);
        $em = $this->getEntityManager();
        $em->persist($route);
        if ($race) {
            $raceResult = new Raceresult()->setOfficialDistance(2.0)->setOfficialTime(1800)->setOfficiallyMeasured(true)->setName('Public map race');
            $activity->setRaceresult($raceResult);
            $em->persist($raceResult);
        }

        $em->persist(new Conf()->setAccount($this->Account)->setCategory('privacy')->setKey('TRAINING_MAP_PUBLIC_MODE')->setValue($privacy));
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('general')->setKey('DISTANCE_UNIT_SYSTEM')->setValue('imperial'));
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('general')->setKey('TEMPERATURE_UNIT')->setValue(TemperatureUnit::FAHRENHEIT));
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('activity-view')->setKey('TRAINING_MAP_ZOOM_ON_SCROLL')->setValue('true'));
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('activity-view')->setKey('TRAINING_LEAFLET_LAYER')->setValue('OpenTopoMap'));
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('activity-view')->setKey('GMAP_PATH_PRECISION')->setValue('1'));
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('activity-view')->setKey('GMAP_PATH_BREAK')->setValue('no'));
        $em->flush();
        $this->assertNull($activity->getTrimp());

        /** @var Connection $db */
        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $db->beginTransaction();
        try {
            $db->executeStatement(
                'INSERT INTO `' . $this->databasePrefix . 'account` (`id`, `username`, `mail`) VALUES (?, ?, ?)',
                [$this->Account->getId(), $this->Account->getUsername(), $this->Account->getMail()]
            );
            $db->executeStatement(
                'INSERT INTO `' . $this->databasePrefix . 'sport` (`id`, `accountid`, `name`) VALUES (?, ?, ?)',
                [$activity->getSport()->getId(), $this->Account->getId(), 'Owner running']
            );
            $db->executeStatement(
                'INSERT INTO `' . $this->databasePrefix . 'route` (`id`, `accountid`, `geohashes`) VALUES (?, ?, ?)',
                [$route->getId(), $this->Account->getId(), 'u0v90mey4wr9|u0v90rp9092c|u0v90xh7kdtg']
            );
            $db->executeStatement(
                'INSERT INTO `' . $this->databasePrefix . 'training`
                (`id`, `accountid`, `sportid`, `routeid`, `time`, `s`, `distance`, `kcal`, `is_public`) VALUES (?, ?, ?, ?, ?, 1800, 2, 200, 1)',
                [$activity->getId(), $this->Account->getId(), $activity->getSport()->getId(), $route->getId(), $activity->getTime()]
            );
            if ($race) {
                $db->insert($this->databasePrefix . 'raceresult', [
                    'activity_id' => $activity->getId(),
                    'accountid' => $this->Account->getId(),
                    'official_distance' => 2.0,
                    'official_time' => 1800,
                    'officially_measured' => 1,
                    'name' => 'Public map race',
                ]);
            }
            $db->commit();

            $crawler = $this->Client->request('GET', '/shared/' . $this->encodeActivityHash($this->idOf($activity)) . '?mode=iframe');
            $this->assertStatusCode(200, $this->Client);
            $this->assertStringEndsWith(' mi', $crawler->filter('#training-overview dd')->first()->text());
            $this->assertSame(
                ['Distance', 'Time', 'avg. Speed', 'Energy'],
                $crawler->filter('#training-overview dt')->each(static fn (Crawler $label): string => $label->text())
            );

            $this->assertWidgetAssets($crawler, $visible);
            $map = $crawler->filter('[data-runalyze-map]');
            $this->assertCount($visible ? 1 : 0, $map);
            $this->assertCount($visible ? 1 : 0, $crawler->filter('#training-map'));
            if ($visible) {
                $this->assertSame('map-' . $activity->getId(), $map->attr('id'));
                $data = json_decode((string) $map->attr('data-runalyze-map'), true, flags: JSON_THROW_ON_ERROR);
                $this->assertTrue($data['scroll']);
                $this->assertSame('OpenTopoMap', $data['layer']);
                $this->assertSame(0, $data['activeRoute']);
                $this->assertCount(1, $data['routes']);
                $this->assertSame(0, $data['routes'][0]['id']);
                $this->assertCount(1, $data['routes'][0]['segments']);
                $this->assertCount(3, $data['routes'][0]['segments'][0]);
                $this->assertSame(['start', 'end'], array_column(array_column($data['routes'][0]['markers'], 'icon'), 'type'));
            }

            $this->assertStringNotContainsString('RunalyzeLeaflet.Routes.addRoute(', (string) $this->Client->getResponse()->getContent());

            $freshPage = $this->requestAsVisitor('/shared/' . $this->encodeActivityHash($this->idOf($activity)) . '?mode=iframe');
            $this->assertStringEndsWith(' mi', $freshPage->filter('#training-overview dd')->first()->text());
            $this->assertWidgetAssets($freshPage, $visible);
            $freshMap = $freshPage->filter('[data-runalyze-map]');
            $this->assertCount($visible ? 1 : 0, $freshMap);
            $this->assertCount($visible ? 1 : 0, $freshPage->filter('#training-map'));
            if ($visible) {
                $this->assertSame(
                    json_decode((string) $map->attr('data-runalyze-map'), true, flags: JSON_THROW_ON_ERROR),
                    json_decode((string) $freshMap->attr('data-runalyze-map'), true, flags: JSON_THROW_ON_ERROR)
                );
            }

            // Preserve the original iframe fixture and exercise populated full-detail rendering separately.
            $db->transactional(function (Connection $db) use ($activity): void {
                $db->update($this->databasePrefix . 'training', [
                    'weatherid' => WeatherCondition::Sunny->value,
                    'weather_source' => WeatherSource::OpenMeteo->value,
                    'temperature' => 10,
                    'wind_speed' => 12,
                    'humidity' => 60,
                    'elapsed_time' => 1845,
                ], [
                    'id' => $activity->getId(),
                    'accountid' => $this->Account->getId(),
                ]);
                $db->insert($this->databasePrefix . 'trackdata', [
                    'activityid' => $activity->getId(),
                    'accountid' => $this->Account->getId(),
                    'time' => '0|900|1800',
                    'distance' => '0|1|2',
                    'temperature' => '10|10|10',
                    'heartrate' => '140|150|160',
                    'pauses' => '[{"time":900,"duration":45,"hr-start":150,"hr-end":120}]',
                ]);
            });

            $detailUrl = '/shared/' . $this->encodeActivityHash($this->idOf($activity));
            $detail = $this->Client->request('GET', $detailUrl);
            $this->assertStatusCode(200, $this->Client);
            $freshDetail = $this->requestAsVisitor($detailUrl, 'Pacific/Kiritimati');

            $temperatureSelector = '#temperature_' . $activity->getId() . '[data-runalyze-chart]';
            foreach ([$detail, $freshDetail] as $page) {
                $detailMap = $page->filter('[data-runalyze-map]');
                $this->assertCount($visible ? 1 : 0, $detailMap);

                if ($visible) {
                    $mapData = json_decode((string) $detailMap->attr('data-runalyze-map'), true, flags: JSON_THROW_ON_ERROR);
                    $this->assertSame('OpenTopoMap', $mapData['layer']);
                    $this->assertTrue($mapData['scroll']);
                    $this->assertCount(1, $mapData['routes']);
                    $this->assertCount(3, array_merge(...$mapData['routes'][0]['segments']));
                    $this->assertSame('mi', $mapData['routes'][0]['segmentsInfoFormatters'][0]['unit']);
                }

                $this->assertCount(1, $page->filter($temperatureSelector));
                $chart = json_decode((string) $page->filter($temperatureSelector)->attr('data-runalyze-chart'), true, flags: JSON_THROW_ON_ERROR);
                $this->assertSame(TemperatureUnit::FAHRENHEIT, $chart['yAxes'][0]['formatter']['unit']);
                $this->assertNotEmpty($chart['series'][0]['data']);
                foreach ($chart['series'][0]['data'] as $point) {
                    $this->assertEqualsWithDelta(50.0, $point[1], PHP_FLOAT_EPSILON);
                }

                $this->assertSame($visible, isset($chart['route']));
                $this->assertStringContainsString('sunny', $page->text());
                $this->assertCount(1, $page->filter('a[href="https://open-meteo.com/"]'));
                $this->assertCount(1, $page->filter('a[href="https://creativecommons.org/licenses/by/4.0/"]'));
                $this->assertCount(0, $page->filter('#training-view-tabbed-misc-notes a[href="https://open-meteo.com/"]'));
                $this->assertCount(1, $page->filter('dl dd')->reduce(
                    static fn ($value): bool => $value->text() === '50 °F'
                ));
                $pauses = $page->filter('#training-view-tabbed-misc-pauses table tbody')->first();
                $this->assertStringContainsString('15:00', $pauses->text());
                $this->assertStringContainsString('0:45', $pauses->text());
            }

            $this->assertSame(
                $detail->filter($temperatureSelector)->attr('data-runalyze-chart'),
                $freshDetail->filter($temperatureSelector)->attr('data-runalyze-chart')
            );

            $this->loginClient($this->Client, $this->registerUniqueAccount(), 'default');
            $signedInDetail = $this->Client->request('GET', '/activity/' . $activity->getId());
            $this->assertStatusCode(200, $this->Client);
            $this->assertCount($visible ? 1 : 0, $signedInDetail->filter('[data-runalyze-map]'));
            $this->assertCount(1, $signedInDetail->filter('article header a[href$="' . $detailUrl . '"][target="_blank"] .fa-link'));
            $this->assertCount(1, $signedInDetail->filter('article header a[href$="/athlete/' . $this->Account->getUsername() . '"][target="_blank"] .fa-table'));
            $signedInChart = json_decode((string) $signedInDetail->filter($temperatureSelector)->attr('data-runalyze-chart'), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame($visible, isset($signedInChart['route']));

            $this->loginClient($this->Client, $this->Account, 'default');
            $ownersDetail = $this->Client->request('GET', '/activity/' . $activity->getId());
            $this->assertStatusCode(200, $this->Client);
            $this->assertCount(1, $ownersDetail->filter('[data-runalyze-map]'));
        } finally {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            } else {
                $db->delete($this->databasePrefix . 'raceresult', [
                    'activity_id' => $activity->getId(),
                    'accountid' => $this->Account->getId(),
                ]);
                $db->delete($this->databasePrefix . 'trackdata', [
                    'activityid' => $activity->getId(),
                    'accountid' => $this->Account->getId(),
                ]);
                $db->delete($this->databasePrefix . 'training', [
                    'id' => $activity->getId(),
                    'accountid' => $this->Account->getId(),
                ]);
                $db->delete($this->databasePrefix . 'route', [
                    'id' => $route->getId(),
                    'accountid' => $this->Account->getId(),
                ]);
                $db->delete($this->databasePrefix . 'sport', [
                    'id' => $activity->getSport()->getId(),
                    'accountid' => $this->Account->getId(),
                ]);
                $db->delete($this->databasePrefix . 'account', [
                    'id' => $this->Account->getId(),
                ]);
            }
        }
    }

    /**
     * @return iterable<string, array{string, bool, 2?: bool}>
     */
    public static function iframeMapPrivacyModes(): iterable
    {
        yield 'always' => [ActivityRoutePrivacy::ALWAYS, true];
        yield 'never' => [ActivityRoutePrivacy::NEVER, false];
        yield 'race only without race result' => [ActivityRoutePrivacy::RACE, false];
        yield 'race only with race result' => [ActivityRoutePrivacy::RACE, true, true];
        yield 'never with race result' => [ActivityRoutePrivacy::NEVER, false, true];
    }

    public function testOldSharedUserActionRedirectsPermanentlyToSharedAthlete(): void
    {
        $this->request('GET', '/shared/' . $this->Account->getUsername() . '/');

        $this->assertStatusCode(301, $this->Client);
        $this->assertSame('/athlete/' . $this->Account->getUsername(), $this->Client->getResponse()->headers->get('Location'));
    }

    public function testSharedUserActionRendersInvalidPageForAnUnknownUsername(): void
    {
        $this->request('GET', '/athlete/this-username-does-not-exist-' . uniqid('', true));

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(
            'no athlete found',
            strtolower((string) $this->Client->getResponse()->getContent())
        );
    }

    public function testPublicUserFeedActionReturnsXmlForAnUnknownUsername(): void
    {
        $this->request('GET', '/athlete/this-username-does-not-exist-' . uniqid('', true) . '/feed');

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('text/xml; charset=UTF-8', $this->Client->getResponse()->headers->get('content-type'));
    }

    public function testPublicUserFeedActionIsReachableWithoutBeingLoggedIn(): void
    {
        $this->request('GET', '/athlete/' . $this->Account->getUsername() . '/feed');

        $this->isSuccessful($this->Client->getResponse(), true);
        $this->assertSame('text/xml; charset=UTF-8', $this->Client->getResponse()->headers->get('content-type'));
        $this->assertStringContainsString('<title>RUNALYZE athlete ' . $this->Account->getUsername() . '</title>', (string) $this->Client->getResponse()->getContent());
    }

    public function testPublicFeedContainsOnlyTheOwnersPublicActivitiesWhenPrivateActivitiesAreExcluded(): void
    {
        $publicActivity = $this->createTrainingForAccount($this->Account, isPublic: true);
        $privateActivity = $this->createTrainingForAccount($this->Account, isPublic: false);
        $otherActivity = $this->createTrainingForAccount($this->getDefaultAccount(), isPublic: true);

        $type = new Type()
            ->setAccount($this->Account)
            ->setSport($publicActivity->getSport())
            ->setName('Tempo session');

        $em = $this->getEntityManager();
        $em->persist($type);
        $publicActivity->setType($type)->setTitle('Public owner activity')->setDistance(10.0);
        $privateActivity->setTitle('Private owner activity');
        $otherActivity->setTitle('Other athlete activity');
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('privacy')->setKey('TRAINING_LIST_PUBLIC')->setValue('true'));
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('privacy')->setKey('TRAINING_LIST_ALL')->setValue('false'));
        $em->flush();

        $this->request('GET', '/athlete/' . $this->Account->getUsername() . '/feed');

        $this->assertStatusCode(200, $this->Client);
        $document = new DOMDocument();
        $this->assertTrue($document->loadXML((string) $this->Client->getResponse()->getContent()));
        $xpath = new DOMXPath($document);
        $this->assertEqualsWithDelta(1.0, $xpath->evaluate('count(/rss/channel/item)'), PHP_FLOAT_EPSILON);
        $title = (string) $xpath->evaluate('string(/rss/channel/item/title)');
        $this->assertStringContainsString('Running (Tempo session)', $title);
        $this->assertStringContainsString(' - 10.00 km - ', $title);
        $this->assertStringContainsString("10.00\u{A0}km", (string) $xpath->evaluate('string(/rss/channel/item/*[local-name()="encoded"])'));
        $this->assertStringContainsString('Public owner activity', $title);
        $this->assertStringContainsString('/shared/' . $this->encodeActivityHash($this->idOf($publicActivity)) . '?utm_medium=feed', (string) $xpath->evaluate('string(/rss/channel/item/link)'));
    }

    public function testFeedContainsNoActivitiesWhenTheOwnerDisablesPublicList(): void
    {
        $this->createTrainingForAccount($this->Account, isPublic: true);
        $em = $this->getEntityManager();
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('privacy')->setKey('TRAINING_LIST_PUBLIC')->setValue('false'));
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('privacy')->setKey('TRAINING_LIST_ALL')->setValue('true'));
        $em->flush();

        $this->request('GET', '/athlete/' . $this->Account->getUsername() . '/feed');

        $this->assertStatusCode(200, $this->Client);
        $document = new DOMDocument();
        $this->assertTrue($document->loadXML((string) $this->Client->getResponse()->getContent()));
        $this->assertEqualsWithDelta(0.0, new DOMXPath($document)->evaluate('count(/rss/channel/item)'), PHP_FLOAT_EPSILON);
    }

    public function testPublicFeedOnlyLinksToPublicActivities(): void
    {
        $publicActivity = $this->createTrainingForAccount($this->Account, isPublic: true);
        $privateActivity = $this->createTrainingForAccount($this->Account, isPublic: false);
        $privateActivity->setTitle('Private feed activity')->setNotes('Private feed notes');
        $privateActivity->setTime(new DateTimeImmutable('2010-06-14 18:45 UTC')->getTimestamp());
        $publicActivity->setDistance(5.0)->setTitle('Public & <activity>')->setNotes('Notes & <img src=x onerror=alert(1)> ]]>');
        $publicActivity->setTime(new DateTimeImmutable('2010-06-15 00:15 UTC')->getTimestamp());

        $em = $this->getEntityManager();
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('general')->setKey('DISTANCE_UNIT_SYSTEM')->setValue('imperial'));
        foreach (['TRAINING_LIST_PUBLIC', 'TRAINING_LIST_ALL'] as $key) {
            $em->persist(new Conf()->setAccount($this->Account)->setCategory('privacy')->setKey($key)->setValue('true'));
        }
        $em->flush();

        $base = 'https://example.test/runalyze';
        $this->Client->request('GET', $base . '/athlete/' . $this->Account->getUsername() . '/feed', server: [
            'SCRIPT_NAME' => '/runalyze/index.php',
            'SCRIPT_FILENAME' => '/var/www/public/index.php',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $content = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString($base . '/shared/' . $this->encodeActivityHash($this->idOf($publicActivity)) . '?utm_medium=feed', $content);
        $this->assertStringContainsString('Private feed activity', $content);
        $this->assertStringNotContainsString('Private feed notes', $content);
        $this->assertStringNotContainsString($base . '/shared/' . $this->encodeActivityHash($this->idOf($privateActivity)) . '?', $content);

        $document = new DOMDocument();
        $this->assertTrue($document->loadXML($content));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('content', 'http://purl.org/rss/1.0/modules/content/');
        $xpath->registerNamespace('atom', 'http://www.w3.org/2005/Atom');
        $this->assertEqualsWithDelta(2.0, $xpath->evaluate('count(/rss/channel/item)'), PHP_FLOAT_EPSILON);
        $this->assertSame($base . '/athlete/' . $this->Account->getUsername() . '/feed', $xpath->evaluate('string(/rss/channel/atom:link/@href)'));
        $publicItem = '/rss/channel/item[link]';
        $publicUrl = $base . '/shared/' . $this->encodeActivityHash($this->idOf($publicActivity)) . '?utm_medium=feed&utm_campaign=feed';
        $this->assertSame($publicUrl, $xpath->evaluate('string(' . $publicItem . '/guid)'));
        $this->assertSame($publicUrl, $xpath->evaluate('string(' . $publicItem . '/link)'));
        $this->assertSame('Tue, 15 Jun 2010 00:15:00 +0000', $xpath->evaluate('string(' . $publicItem . '/pubDate)'));
        $this->assertSame('Mon, 14 Jun 2010 00:00:00 +0000', $xpath->evaluate('string(/rss/channel/item[not(link)]/pubDate)'));
        $this->assertStringContainsString('3.11', (string) $xpath->evaluate('string(' . $publicItem . '/title)'));
        $this->assertStringContainsString('Public & <activity>', (string) $xpath->evaluate('string(' . $publicItem . '/title)'));
        $description = (string) $xpath->evaluate('string(' . $publicItem . '/content:encoded)');
        $this->assertStringContainsString('Notes &amp; &lt;img src=x onerror=alert(1)&gt;', $description);
        $this->assertStringNotContainsString('<img', $description);
        $this->assertEqualsWithDelta(0.0, $xpath->evaluate('count(/rss/channel/item[not(link)]/guid)'), PHP_FLOAT_EPSILON);

        $this->request('GET', '/athlete/unknown-feed-owner/feed');
        $this->assertStatusCode(200, $this->Client);
        $this->assertTrue($document->loadXML((string) $this->Client->getResponse()->getContent()));
        $this->assertEqualsWithDelta(0.0, new DOMXPath($document)->evaluate('count(/rss/channel/item)'), PHP_FLOAT_EPSILON);
    }

    #[DataProvider('publicSumPlotPeriods')]
    public function testPublicSumPlotKeepsItsOwnerAndFiltersInNavigation(string $period, string $title): void
    {
        $em = $this->getEntityManager();
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('privacy')->setKey('TRAINING_LIST_PUBLIC')->setValue('true'));
        $em->flush();

        $url = '/runalyze/athlete/' . $this->Account->getUsername();
        $ownerSport = $this->findSportOf($this->Account, InternalSport::Running);
        $sport = $ownerSport->getId();
        $year = (int) date('Y') - 2;
        $ownerTime = new DateTimeImmutable($year . '-06-15 12:00 UTC')->getTimestamp();
        $viewer = $this->getDefaultAccount();
        $viewerTime = new DateTimeImmutable(($year + 1) . '-06-15 12:00 UTC')->getTimestamp();
        $publicActivity = new Training()->setAccount($this->Account)->setSport($ownerSport)->setTime($ownerTime)->setS(1800.0)->setDistance(5.0)->setPublic(true);
        $privateActivity = new Training()->setAccount($this->Account)->setSport($ownerSport)->setTime($ownerTime)->setS(1800.0)->setDistance(5.0)->setPublic(false);
        $olderPrivateActivity = new Training()->setAccount($this->Account)->setSport($ownerSport)->setTime(new DateTimeImmutable(($year - 1) . '-06-15 12:00 UTC')->getTimestamp())->setS(1800.0)->setDistance(5.0)->setPublic(false);
        $em->persist($publicActivity);
        $em->persist($privateActivity);
        $em->persist($olderPrivateActivity);
        $em->persist($this->getActivityForDefaultAccount($viewerTime));
        $em->flush();

        $publicActivity->setTrimp(42);
        $privateActivity->setTrimp(100);
        $olderPrivateActivity->setTrimp(100);
        $em->flush();

        $em->refresh($publicActivity);
        $em->refresh($privateActivity);
        $em->refresh($olderPrivateActivity);
        $this->assertSame(42, $publicActivity->getTrimp());
        $this->assertSame(100, $privateActivity->getTrimp());
        $this->assertSame(100, $olderPrivateActivity->getTrimp());
        $this->loginClient($this->Client, $viewer, 'default');
        $query = '?type=' . $period . '&y=' . $year . '&sportid=' . $sport . '&group=types&analysis=trimp';
        $crawler = $this->Client->request('GET', $url . $query, server: [
            'SCRIPT_NAME' => '/runalyze/index.php',
            'SCRIPT_FILENAME' => '/var/www/public/index.php',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString($title, $crawler->filter('header h1')->text());
        $this->assertGreaterThan(0, $crawler->filter('details a[aria-current="true"][href="' . $url . $query . '"]')->count());
        $this->assertCount(0, $crawler->filter('details a[href*="y=' . ($year - 1) . '&"]'));
        $chart = $crawler->filter('[data-runalyze-chart]');
        $this->assertCount(1, $chart);
        $this->assertSame($period . 'KM' . $year . '_' . $sport, $chart->attr('id'));
        $this->assertNotEmpty($chart->attr('data-runalyze-chart-error'));
        $spec = json_decode((string) $chart->attr('data-runalyze-chart'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('category', $spec['xAxis']['type']);
        $this->assertSame('bar', $spec['series'][0]['type']);
        $this->assertEqualsWithDelta(42.0, array_sum(array_column($spec['series'][0]['data'], 1)), PHP_FLOAT_EPSILON);
        $this->assertStringNotContainsString('RunalyzePlot.preparePlot(', (string) $this->Client->getResponse()->getContent());

        $publicUrl = '/athlete/' . $this->Account->getUsername();
        $freshPage = $this->requestAsVisitor($publicUrl . $query);
        $this->assertStringContainsString($title, $freshPage->filter('header h1')->text());
        $this->assertGreaterThan(0, $freshPage->filter('details a[aria-current="true"][href="' . $publicUrl . $query . '"]')->count());
        $this->assertCount(0, $freshPage->filter('details a[href*="y=' . ($year - 1) . '&"]'));
        $freshChart = $freshPage->filter('[data-runalyze-chart]');
        $this->assertCount(1, $freshChart);
        $this->assertSame($spec, json_decode((string) $freshChart->attr('data-runalyze-chart'), true, flags: JSON_THROW_ON_ERROR));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function publicSumPlotPeriods(): iterable
    {
        yield 'weekly totals' => ['week', 'Weekly chart:'];
        yield 'monthly totals' => ['month', 'Monthly chart:'];
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function sharedStartTimes(): iterable
    {
        yield 'empty account' => [0, '—'];
        yield 'account with history' => [1276603200, '15.06.2010'];
        yield 'local time just after midnight' => [new DateTimeImmutable('2010-06-15 00:15 UTC')->getTimestamp(), '15.06.2010'];
    }

    #[DataProvider('privateActivityModes')]
    public function testPublicStatisticsContainPrivateActivitiesOnlyIfTheyAreListed(bool $showPrivateActivities, string $activities, string $firstActivity): void
    {
        self::getContainer()->get(ConfigurationUpdater::class)->updatePrivacyDetails($this->Account, [
            'TRAINING_LIST_PUBLIC' => 'true',
            'TRAINING_LIST_STATISTICS' => 'true',
            'TRAINING_LIST_ALL' => $showPrivateActivities ? 'true' : 'false',
        ]);
        $this->createTrainingForAccount($this->Account, isPublic: true)->setTime(new DateTimeImmutable('2020-06-15 UTC')->getTimestamp());
        $this->createTrainingForAccount($this->Account, isPublic: false)->setTime(new DateTimeImmutable('2019-05-10 UTC')->getTimestamp());
        $this->getEntityManager()->flush();

        $rows = $this->Client->request('GET', '/athlete/' . $this->Account->getUsername())->filter('#statistics-general tr');

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame($activities, $rows->eq(0)->filter('td')->last()->text());
        $this->assertSame($firstActivity, $rows->eq(1)->filter('td')->last()->text());
    }

    /**
     * @return iterable<string, array{bool, string, string}>
     */
    public static function privateActivityModes(): iterable
    {
        yield 'only public activities' => [false, '1x', '15.06.2020'];
        yield 'all activities' => [true, '2x', '10.05.2019'];
    }

    public function testOnlySharedActivitiesMayBeEmbeddedByOtherWebsites(): void
    {
        $contentPolicy = "script-src 'self'; object-src 'none'; base-uri 'self'";

        foreach (['/shared/1', '/shared/1&legacy', '/shared/1?mode=iframe'] as $uri) {
            $this->request('GET', $uri);
            $this->assertSame($contentPolicy, $this->Client->getResponse()->headers->get('Content-Security-Policy'));
        }

        foreach (['/athlete/unknown', '/en/login'] as $uri) {
            $this->request('GET', $uri);
            $this->assertSame($contentPolicy . "; frame-ancestors 'self'", $this->Client->getResponse()->headers->get('Content-Security-Policy'));
            $this->assertSame('nosniff', $this->Client->getResponse()->headers->get('X-Content-Type-Options'));
        }
    }

    #[DataProvider('sharedStartTimes')]
    public function testPublicAthleteShowsOnlyTheOwnersFirstActivityDate(int $startTime, string $expectedDate): void
    {
        $updater = self::getContainer()->get(ConfigurationUpdater::class);
        $updater->updatePrivacyDetails($this->Account, [
            'TRAINING_LIST_PUBLIC' => 'true',
            'TRAINING_LIST_STATISTICS' => 'true',
        ]);
        $updater->updateStartTime($this->Account, $startTime);

        $viewer = $this->getDefaultAccount();
        $updater->updateStartTime($viewer, 946728000);
        $viewer->setTimezone(TimezoneIds::idOf('Europe/Berlin'));
        $this->Account->setTimezone(TimezoneIds::idOf('America/New_York'));
        $this->getEntityManager()->flush();

        if ($startTime !== 0) {
            $activity = new Training()
                ->setAccount($this->Account)
                ->setSport($this->findSportOf($this->Account, InternalSport::Running))
                ->setTime($startTime)
                ->setS(1800.0)
                ->setPublic(true);
            $this->getEntityManager()->persist($activity);
            $this->getEntityManager()->flush();
        }

        $this->loginClient($this->Client, $viewer, 'default');
        $crawler = $this->Client->request('GET', '/athlete/' . $this->Account->getUsername());

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame($expectedDate, $crawler->filter('#statistics-general tr')->eq(1)->filter('td')->last()->text());

        $freshPage = $this->requestAsVisitor('/athlete/' . $this->Account->getUsername());
        $this->assertSame($expectedDate, $freshPage->filter('#statistics-general tr')->eq(1)->filter('td')->last()->text());
    }

    #[DataProvider('publicActivityListVisibility')]
    public function testPublicAthleteRowsOpenTheSharedActivityInTheDeploymentPath(bool $showPrivateActivities): void
    {
        $publicActivity = $this->createTrainingForAccount($this->Account, isPublic: true);
        $privateActivity = $this->createTrainingForAccount($this->Account, isPublic: false);
        $em = $this->getEntityManager();
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('privacy')->setKey('TRAINING_LIST_PUBLIC')->setValue('true'));
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('privacy')->setKey('TRAINING_LIST_ALL')->setValue($showPrivateActivities ? 'true' : 'false'));
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('general')->setKey('DISTANCE_UNIT_SYSTEM')->setValue('imperial'));
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('general')->setKey('HEART_RATE_UNIT')->setValue('bpm'));
        $em->persist(new Conf()->setAccount($this->Account)->setCategory('activity-view')->setKey('TRAINING_DECIMALS')->setValue('2'));
        $em->flush();

        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $db);
        $accountId = $this->idOf($this->Account);
        $sportId = $this->idOf($publicActivity->getSport());
        $publicId = $this->idOf($publicActivity);
        $privateId = $this->idOf($privateActivity);

        // Both the DBAL browser and the legacy row renderer must see these fixtures.
        $db->transactional(function (Connection $db) use ($accountId, $sportId, $publicActivity, $privateActivity): void {
            $db->executeStatement('INSERT INTO ' . $this->databasePrefix . 'sport (id, accountid, name) VALUES (?, ?, ?)', [$sportId, $accountId, 'Running']);

            $dataset = 'INSERT INTO ' . $this->databasePrefix . 'dataset (accountid, keyid, active, position, privacy) VALUES (?, ?, 1, ?, ?)';
            $db->executeStatement($dataset, [$accountId, DatasetKey::Distance->value, 1, 1]);
            $db->executeStatement($dataset, [$accountId, DatasetKey::Title->value, 2, 1]);
            $db->executeStatement($dataset, [$accountId, DatasetKey::HeartrateAverage->value, 3, 0]);

            $insert = 'INSERT INTO ' . $this->databasePrefix . 'training (id, accountid, sportid, time, s, distance, title, pulse_avg, is_public) VALUES (?, ?, ?, ?, 1800, 5, ?, ?, ?)';
            $db->executeStatement($insert, [$publicActivity->getId(), $accountId, $sportId, $publicActivity->getTime(), 'Public browser run', 177, 1]);
            $db->executeStatement($insert, [$privateActivity->getId(), $accountId, $sportId, $privateActivity->getTime(), 'Private browser run', 188, 0]);
        });

        try {
            $base = 'https://example.test/runalyze';
            $time = $publicActivity->getTime();
            $crawler = $this->Client->request('GET', $base . '/athlete/' . $this->Account->getUsername() . '?start=' . ($time - 86400) . '&end=' . ($time + 86400), server: [
                'SCRIPT_NAME' => '/runalyze/index.php',
                'SCRIPT_FILENAME' => '/var/www/public/index.php',
            ]);

            $this->assertStatusCode(200, $this->Client);
            $rows = $crawler->filter('#data-browser-container tr.training');
            $this->assertCount($showPrivateActivities ? 2 : 1, $rows);
            $this->assertCount(0, $rows->filter('[onclick]'));
            $this->assertCount(1, $rows->filter('a.training[rel]'));
            $this->assertCount(1, $rows->filter('[data-runalyze-training-url]'));

            $publicRow = $rows->filter('#training_' . $publicActivity->getId());
            $this->assertSame((string) $publicActivity->getId(), $publicRow->filter('a.training')->attr('rel'));
            $this->assertSame(
                $base . '/shared/' . $this->encodeActivityHash($this->idOf($publicActivity)),
                $publicRow->filter('a.training')->attr('data-runalyze-training-url')
            );
            $this->assertCount(0, $rows->filter('#training_' . $privateActivity->getId()));

            $freshPage = $this->requestAsVisitor('/athlete/' . $this->Account->getUsername() . '?start=' . ($time - 86400) . '&end=' . ($time + 86400));
            $freshRows = $freshPage->filter('#data-browser-container tr.training');
            $this->assertCount($showPrivateActivities ? 2 : 1, $freshRows);
            $this->assertCount(1, $freshRows->filter('#training_' . $publicId . ' [data-runalyze-training-url]'));
            $this->assertCount(0, $freshRows->filter('#training_' . $privateId . ' [data-runalyze-training-url]'));

            foreach ([$crawler, $freshPage] as $page) {
                $browser = $page->filter('#data-browser-container');
                $publicRow = $browser->filter('#training_' . $publicId);
                $this->assertStringContainsString('Public browser run', $publicRow->text());
                $this->assertStringContainsString('3.11', $publicRow->text());
                $this->assertStringContainsString('mi', $publicRow->text());
                $this->assertStringNotContainsString('177', $publicRow->text());
                $this->assertStringNotContainsString('188', $browser->filter('tr.training')->text());
                $this->assertStringNotContainsString('HR', $browser->filter('thead')->text());
                if ($showPrivateActivities) {
                    $this->assertStringContainsString('Private browser run', $browser->text());
                } else {
                    $this->assertStringNotContainsString('Private browser run', $browser->text());
                }
            }
        } finally {
            $db->transactional(function (Connection $db) use ($accountId, $sportId, $publicId, $privateId): void {
                $db->executeStatement('DELETE FROM ' . $this->databasePrefix . 'training WHERE accountid = ? AND id IN (?, ?)', [$accountId, $publicId, $privateId]);
                $db->executeStatement('DELETE FROM ' . $this->databasePrefix . 'dataset WHERE accountid = ? AND keyid IN (?, ?, ?)', [$accountId, DatasetKey::Distance->value, DatasetKey::Title->value, DatasetKey::HeartrateAverage->value]);
                $db->executeStatement('DELETE FROM ' . $this->databasePrefix . 'sport WHERE accountid = ? AND id = ?', [$accountId, $sportId]);
            });
        }
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function publicActivityListVisibility(): iterable
    {
        yield 'all activities without private links' => [true];
        yield 'public activities only' => [false];
    }

    public function testIframeShowsActivityWithoutVO2max(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, isPublic: true)
            ->setSport($this->getDefaultAccountsCyclingSport());
        $this->getTrainingRepository()->save($activity);
        $this->assertNull($activity->getVO2max());

        /** @var Connection $db */
        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $db->beginTransaction();
        try {
            $this->insertPublicActivity($db, $activity);

            $crawler = $this->Client->request('GET', '/shared/' . $this->encodeActivityHash($this->idOf($activity)) . '?mode=iframe');

            $this->assertStatusCode(200, $this->Client);
            $this->assertCount(1, $crawler->filter('#shared-iframe #training-overview'));
            $this->assertStringNotContainsString('max', $crawler->filter('#training-overview')->text());
        } finally {
            $db->rollBack();
        }
    }

    public function testSharedActivityWithoutDurationHasNoPaceMetadata(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, isPublic: true)
            ->setDistance(5.0)
            ->setS(0.0);
        $this->getTrainingRepository()->save($activity);
        /** @var Connection $db */
        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $db->beginTransaction();
        try {
            $this->insertPublicActivity($db, $activity);

            $page = $this->Client->request('GET', '/shared/' . $this->encodeActivityHash($this->idOf($activity)));

            $this->assertStatusCode(200, $this->Client);
            $this->assertCount(1, $page->filter('meta[property="fitness:distance:value"]'));
            $this->assertCount(0, $page->filter('meta[property="fitness:pace:value"]'));
        } finally {
            $db->rollBack();
        }
    }
}
