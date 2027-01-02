<?php

declare(strict_types=1);

namespace App\Tests\Controller\Activity;

use App\Component\Account\Gender;
use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\Conf;
use App\Entity\Route;
use App\Entity\Trackdata;
use App\Entity\Training;
use App\Repository\TrainingRepository;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\AgeGrade\Lookup;
use Runalyze\AgeGrade\Table\FemaleTable;
use Symfony\Component\DomCrawler\Crawler;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class ViewControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    private string $databasePrefix;

    protected function setUp(): void
    {
        parent::setUp();

        $this->databasePrefix = (string) self::getContainer()->getParameter('database_prefix.unittest');

        $this->Account = $this->registerUniqueAccount();
    }

    private function getTrainingRepository(): TrainingRepository
    {
        return $this->getEntityManager()
            ->getRepository(Training::class);
    }

    private function request(string $method, string $uri): void
    {
        ob_start();
        $this->Client->request($method, $uri);
        ob_end_clean();
    }

    private function createTrainingForAccount(Account $account, bool $isPublic = false, ?Route $route = null): Training
    {
        $activity = new Training()
            ->setAccount($account)
            ->setSport($this->findSportOf($account, InternalSport::Running))
            ->setTime(time())
            ->setS(1800.0)
            ->setPublic($isPublic)
            ->setRoute($route);

        $this->getTrainingRepository()
            ->save($activity);

        return $activity;
    }

    public function testDisplayActionRequiresAuthentication(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);

        $this->request('GET', '/activity/' . $activity->getId());

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testDisplayActionReturns404ForAnUnknownId(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->request('GET', '/activity/999999999?silent=1');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testDisplayActionAllowsViewingOwnPrivateActivity(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, isPublic: false);
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->request('GET', '/activity/' . $activity->getId() . '?silent=1');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString(
            'Failed to start the session',
            (string) $this->Client->getResponse()
                ->getContent()
        );
    }

    public function testDisplayActionReturns404ForAPrivateActivityBelongingToAnotherAccount(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $activity = $this->createTrainingForAccount($otherAccount, isPublic: false);

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->request('GET', '/activity/' . $activity->getId() . '?silent=1');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testDisplayActionAllowsViewingAPublicActivityBelongingToAnotherAccount(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $activity = $this->createTrainingForAccount($otherAccount, isPublic: true);

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->request('GET', '/activity/' . $activity->getId() . '?silent=1');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString(
            'Failed to start the session',
            (string) $this->Client->getResponse()
                ->getContent()
        );
    }

    public function testActivityUsesTheOwnersMetadataAndTheSignedInAccountsNavigation(): void
    {
        $owner = $this->registerUniqueAccount()->setGender(Gender::Female)->setBirthyear(1980);
        $viewer = $this->getEntityManager()->getRepository(Account::class)->find($this->Account->getId());
        $this->assertInstanceOf(Account::class, $viewer);

        $activity = $this->createTrainingForAccount($owner, isPublic: true);
        $previous = $this->createTrainingForAccount($viewer)->setTime($activity->getTime() - 10);
        $next = $this->createTrainingForAccount($viewer)->setTime($activity->getTime() + 10);
        $ownersPrivateActivity = $this->createTrainingForAccount($owner)->setTime($activity->getTime());
        $this->getEntityManager()->flush();

        $id = $this->idOf($activity);
        $ownerId = $this->idOf($owner);
        $sportId = $this->idOf($activity->getSport());
        /** @var Connection $db */
        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $typeId = null;
        $equipmentTypeId = null;
        $equipmentId = null;
        $tagId = null;

        $db->beginTransaction();
        try {
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'account (id, username, mail) VALUES (?, ?, ?)',
                [$ownerId, $owner->getUsername(), $owner->getMail()]
            );
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'sport (id, accountid, name, internal_sport_id) VALUES (?, ?, ?, ?)',
                [$sportId, $ownerId, 'Owner running', InternalSport::Running->value]
            );
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'type (accountid, sportid, name) VALUES (?, ?, ?)',
                [$ownerId, $sportId, 'Owner intervals']
            );
            $typeId = (int) $db->lastInsertId();

            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'training (id, accountid, sportid, time, typeid, title, s, distance, is_public) VALUES (?, ?, ?, ?, ?, ?, 1800, 5, 1)',
                [$id, $ownerId, $sportId, $activity->getTime(), $typeId, 'Morning run']
            );
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'equipment_type (accountid, name) VALUES (?, ?)',
                [$ownerId, '<Shoes>']
            );
            $equipmentTypeId = (int) $db->lastInsertId();

            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'equipment (accountid, typeid, name, notes) VALUES (?, ?, ?, ?)',
                [$ownerId, $equipmentTypeId, 'Road <2026>', '']
            );
            $equipmentId = (int) $db->lastInsertId();
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'activity_equipment (activityid, equipmentid) VALUES (?, ?)',
                [$id, $equipmentId]
            );

            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'tag (accountid, tag) VALUES (?, ?)',
                [$ownerId, 'Run & walk']
            );
            $tagId = (int) $db->lastInsertId();
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'activity_tag (activityid, tagid) VALUES (?, ?)',
                [$id, $tagId]
            );
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'raceresult (activity_id, accountid, official_distance, official_time) VALUES (?, ?, 5, 1800)',
                [$id, $ownerId]
            );

            $db->commit();

            $this->loginClient($this->Client, $viewer, 'default');
            $page = $this->Client->request('GET', '/activity/' . $id);

            $this->assertStatusCode(200, $this->Client);
            $this->assertSame('Owner intervals: Morning run', $page->filter('article h1')->text());
            $equipment = $page->filter('dl dd')->reduce(static fn ($value): bool => $value->text() === 'Road <2026>');
            $this->assertCount(1, $equipment);
            $this->assertSame('<Shoes>', $equipment->previousAll()->first()->text());
            $this->assertCount(1, $page->filter('dl dd')->reduce(static fn ($value): bool => $value->text() === '#Run & walk'));
            $this->assertCount(0, $page->filter('dl dd a[href*="equipmentid"], dl dd a[href*="tagid"]'));
            $this->assertCount(0, $page->filter('a[href*="/export/"], a[href*="/edit"], a[href*="/elevation-info"], a[href*="/vo2max-info"]'));
            $this->assertCount(1, $page->filter('article header a[href$="/shared/' . base_convert((string) $id, 10, 35) . '"]'));
            $this->assertCount(1, $page->filter('article nav a[href="activity/' . $previous->getId() . '"] .fa-chevron-left'));
            $this->assertCount(1, $page->filter('article nav a[href="activity/' . $next->getId() . '"] .fa-chevron-right'));
            $this->assertCount(0, $page->filter('article nav a[href="activity/' . $ownersPrivateActivity->getId() . '"]'));

            $year = (int) date('Y');
            $grade = new Lookup(new FemaleTable(), $year - 1980)
                ->getAgeGrade(5.0, 1800, $year - (int) date('Y', $activity->getTime()));
            $expectedGrade = 'Age grade: ' . number_format(100 * $grade->getPerformance(), 2) . ' %';
            $this->assertStringContainsString($expectedGrade, $page->filter('#training-view-tabbed-misc-notes')->text());

            $sharedPage = $this->Client->request('GET', '/shared/' . base_convert((string) $id, 10, 35));
            $this->assertStatusCode(200, $this->Client);
            $this->assertStringContainsString($expectedGrade, $sharedPage->filter('#training-view-tabbed-misc-notes')->text());
            $this->assertCount(1, $sharedPage->filter('dl dd')->reduce(
                static fn ($value): bool => $value->text() === 'Road <2026>'
            ));
            $this->assertCount(1, $sharedPage->filter('dl dd')->reduce(
                static fn ($value): bool => $value->text() === '#Run & walk'
            ));
            $this->assertCount(0, $sharedPage->filter('dl dd a[href*="equipmentid"], dl dd a[href*="tagid"]'));

            $this->loginClient($this->Client, $owner, 'default');
            $dashboard = $this->Client->request('GET', '/dashboard?id=' . $id);
            $this->assertStatusCode(200, $this->Client);
            $this->assertStringContainsString($expectedGrade, $dashboard->filter('#training-view-tabbed-misc-notes')->text());
        } finally {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            } else {
                $db->delete($this->databasePrefix . 'activity_equipment', [
                    'activityid' => $id,
                ]);
                $db->delete($this->databasePrefix . 'activity_tag', [
                    'activityid' => $id,
                ]);
                $db->delete($this->databasePrefix . 'raceresult', [
                    'activity_id' => $id,
                    'accountid' => $ownerId,
                ]);
                $db->delete($this->databasePrefix . 'training', [
                    'id' => $id,
                    'accountid' => $ownerId,
                ]);
                if ($equipmentId !== null) {
                    $db->delete($this->databasePrefix . 'equipment', [
                        'id' => $equipmentId,
                        'accountid' => $ownerId,
                    ]);
                }
                if ($equipmentTypeId !== null) {
                    $db->delete($this->databasePrefix . 'equipment_type', [
                        'id' => $equipmentTypeId,
                        'accountid' => $ownerId,
                    ]);
                }
                if ($tagId !== null) {
                    $db->delete($this->databasePrefix . 'tag', [
                        'id' => $tagId,
                        'accountid' => $ownerId,
                    ]);
                }
                if ($typeId !== null) {
                    $db->delete($this->databasePrefix . 'type', [
                        'id' => $typeId,
                        'accountid' => $ownerId,
                    ]);
                }
                $db->delete($this->databasePrefix . 'sport', [
                    'id' => $sportId,
                    'accountid' => $ownerId,
                ]);
                $db->delete($this->databasePrefix . 'account', [
                    'id' => $ownerId,
                ]);
            }
        }
    }

    #[DataProvider('shareMenuVariants')]
    public function testDisplayActionRendersTheShareMenuWithTheRequestUrl(bool $isPublic, string $host, bool $dashboard = false): void
    {
        $activity = $this->createTrainingForAccount($this->Account, $isPublic);
        $next = $this->createTrainingForAccount($this->Account)->setTime($activity->getTime());
        $this->getEntityManager()->flush();
        $id = $this->idOf($activity);
        $sportId = $this->idOf($activity->getSport());
        $accountId = $this->idOf($this->Account);
        /** @var Connection $db */
        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $db->beginTransaction();
        try {
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'sport (id, accountid, name) VALUES (?, ?, ?)',
                [$sportId, $accountId, 'Running']
            );
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'training (id, accountid, sportid, time, s, distance, is_public, title, partner) VALUES (?, ?, ?, ?, 1800, 5, ?, ?, ?)',
                [$id, $accountId, $sportId, $activity->getTime(), (int) $isPublic, 'Tempo & hills', 'Alex & Sam']
            );
            $db->commit();

            $this->loginClient($this->Client, $this->Account, 'default');
            $base = 'https://' . $host . '/runalyze';
            $path = $dashboard ? '/dashboard?id=' . $id : '/activity/' . $id;
            $page = $this->Client->request('GET', $base . $path, server: [
                'SCRIPT_NAME' => '/runalyze/index.php',
                'SCRIPT_FILENAME' => '/var/www/public/index.php',
            ]);
            $this->assertStatusCode(200, $this->Client);

            $this->assertCount(1, $page->filter('article nav a[href="activity/' . $next->getId() . '"] .fa-chevron-right'));
            $this->assertSame('Alex & Sam', $page->filter('dl dd a[href*="partner"]')->text());

            $sharedUrl = $base . '/shared/' . base_convert((string) $id, 10, 35);
            $this->assertCount($isPublic ? 1 : 0, $page->filter('article header a[href="' . $sharedUrl . '"]'));
            $twitter = $page->filter('article header a[href^="https://twitter.com/intent/tweet?"]');
            parse_str((string) parse_url((string) $twitter->attr('href'), PHP_URL_QUERY), $tweet);
            $this->assertArrayNotHasKey('via', $tweet);
            $tweetText = $tweet['text'] ?? null;
            $this->assertIsString($tweetText);
            $this->assertStringContainsString('Tempo & hills', $tweetText);

            $facebook = $page->filter('article header a[href^="https://www.facebook.com/dialog/feed?"]');
            $googlePlus = $page->filter('article header a[href^="https://plus.google.com/share?"]');
            if ($isPublic && $host !== 'localhost') {
                $this->assertSame($sharedUrl . '?utm_medium=referral&utm_source=twitter', $tweet['url']);
                parse_str((string) parse_url((string) $facebook->attr('href'), PHP_URL_QUERY), $facebookParameters);
                $this->assertSame($sharedUrl . '?utm_medium=referral&utm_source=facebook', $facebookParameters['link']);
                $this->assertSame($base . '/assets/images/runalyze.png', $facebookParameters['picture']);
                $this->assertCount(1, $googlePlus);
            } else {
                $this->assertArrayNotHasKey('url', $tweet);
                $this->assertCount(0, $facebook);
                $this->assertCount(0, $googlePlus);
            }
        } finally {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            } else {
                $db->delete($this->databasePrefix . 'training', [
                    'id' => $id,
                    'accountid' => $accountId,
                ]);
                $db->delete($this->databasePrefix . 'sport', [
                    'id' => $sportId,
                    'accountid' => $accountId,
                ]);
            }
        }
    }

    /**
     * @return iterable<string, array{bool, string, 2?: bool}>
     */
    public static function shareMenuVariants(): iterable
    {
        yield 'public activity' => [true, 'example.test'];
        yield 'private activity' => [false, 'example.test'];
        yield 'public activity on localhost' => [true, 'localhost'];
        yield 'public activity in the dashboard' => [true, 'example.test', true];
    }

    private function activityWriteToken(string $action): string
    {
        $crawler = $this->Client->request('GET', '/settings/account');
        $this->assertStatusCode(200, $this->Client);
        $token = $crawler->filter('meta[name="runalyze-activity-' . $action . '-token"]')->attr('content');
        $this->assertNotNull($token);
        $this->assertNotSame('', $token);

        return $token;
    }

    public function testActivityWritesReturn404ForAnUnknownActivityWithValidTokens(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        foreach (['delete', 'privacy'] as $action) {
            $token = $this->activityWriteToken($action);
            $this->Client->request('POST', '/activity/999999999/' . $action, [
                '_token' => $token,
            ]);
            $this->assertStatusCode(404, $this->Client);
        }
    }

    public function testActivityWritesRequireAuthentication(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);
        $id = $this->idOf($activity);

        foreach (['delete', 'privacy'] as $action) {
            $this->Client->request('POST', '/activity/' . $id . '/' . $action);
            $this->isSuccessful($this->Client->getResponse(), false);
        }

        $this->getEntityManager()
            ->clear();
        $reloaded = $this->getTrainingRepository()
            ->find($id);
        $this->assertInstanceOf(Training::class, $reloaded);
        $this->assertFalse($reloaded->isPublic());
    }

    public function testActivityWritesRejectObsoleteGetActionsAndInvalidTokens(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);
        $id = $this->idOf($activity);
        $this->loginClient($this->Client, $this->Account, 'default');

        foreach (['delete', 'changePrivacy'] as $action) {
            $this->request('GET', '/activity/' . $id . '?action=' . $action);
            $this->assertStatusCode(400, $this->Client);
        }

        $deleteToken = $this->activityWriteToken('delete');
        $privacyToken = $this->activityWriteToken('privacy');

        foreach (['delete', 'privacy'] as $action) {
            $url = '/activity/' . $id . '/' . $action;
            $this->request('GET', $url);
            $this->assertStatusCode(405, $this->Client);
            $this->Client->request('POST', $url);
            $this->assertStatusCode(403, $this->Client);
            $this->Client->request('POST', $url, [
                '_token' => 'invalid',
            ]);
            $this->assertStatusCode(403, $this->Client);
            $token = $action === 'delete' ? $deleteToken : $privacyToken;
            $this->Client->request('POST', $url . '?_token=' . rawurlencode($token));
            $this->assertStatusCode(403, $this->Client);
            $this->Client->jsonRequest('POST', $url, [
                '_token' => $token,
            ]);
            $this->assertStatusCode(403, $this->Client);
            $this->Client->request('POST', $url, [
                '_token' => $action === 'delete' ? $privacyToken : $deleteToken,
            ]);
            $this->assertStatusCode(403, $this->Client);
        }

        $this->getEntityManager()
            ->clear();
        $reloaded = $this->getTrainingRepository()
            ->find($id);
        $this->assertInstanceOf(Training::class, $reloaded);
        $this->assertFalse($reloaded->isPublic());
    }

    public function testDisplayActionChangePrivacyTogglesPrivacyForOwnActivity(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, isPublic: false);
        $this->loginClient($this->Client, $this->Account, 'default');

        $token = $this->activityWriteToken('privacy');
        $this->Client->request('POST', '/activity/' . $activity->getId() . '/privacy', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString(
            'Failed to start the session',
            (string) $this->Client->getResponse()
                ->getContent()
        );

        $this->getEntityManager()
            ->clear();
        $reloadedActivity = $this->getTrainingRepository()
            ->find($activity->getId());
        $this->assertInstanceOf(Training::class, $reloadedActivity);
        $this->assertTrue($reloadedActivity->isPublic());
    }

    public function testDisplayActionChangePrivacyReturns404WhenNotOwnerEvenForAPublicActivity(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $activity = $this->createTrainingForAccount($otherAccount, isPublic: true);

        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->activityWriteToken('privacy');
        $this->Client->request('POST', '/activity/' . $activity->getId() . '/privacy', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(404, $this->Client);

        $this->getEntityManager()
            ->clear();
        $reloadedActivity = $this->getTrainingRepository()
            ->find($activity->getId());
        $this->assertInstanceOf(Training::class, $reloadedActivity);
        $this->assertTrue($reloadedActivity->isPublic(), "The other account's activity must remain unchanged.");
    }

    public function testDisplayActionDeleteRemovesOwnActivity(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);
        $activityId = $this->idOf($activity);
        $this->loginClient($this->Client, $this->Account, 'default');

        $token = $this->activityWriteToken('delete');
        $this->Client->request('POST', '/activity/' . $activityId . '/delete', [
            '_token' => $token,
        ], [], [
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);

        $this->assertStatusCode(204, $this->Client);
        $this->assertSame('', $this->Client->getResponse()->getContent());

        $this->getEntityManager()
            ->clear();
        $this->assertNull($this->getTrainingRepository()->find($activityId));
    }

    public function testDisplayActionDeleteReturns404WhenNotOwnerEvenForAPublicActivity(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $activity = $this->createTrainingForAccount($otherAccount, isPublic: true);
        $activityId = $this->idOf($activity);

        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->activityWriteToken('delete');
        $this->Client->request('POST', '/activity/' . $activityId . '/delete', [
            '_token' => $token,
        ], [], [
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);

        $this->assertStatusCode(404, $this->Client);

        $this->getEntityManager()
            ->clear();
        $this->assertInstanceOf(Training::class, $this->getTrainingRepository()->find($activityId), "The other account's activity must not have been deleted.");
    }

    public function testVo2maxInfoActionRequiresAuthentication(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);

        $this->request('GET', '/activity/' . $activity->getId() . '/vo2max-info');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testVo2maxInfoActionReturns404ForAnUnknownId(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->request('GET', '/activity/999999999/vo2max-info');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testVo2maxInfoActionReturns404ForAnActivityBelongingToAnotherAccount(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $activity = $this->createTrainingForAccount($otherAccount);

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->request('GET', '/activity/' . $activity->getId() . '/vo2max-info');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testVo2maxInfoIsNotAvailableForAnActivityWithoutVO2max(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->request('GET', '/activity/' . $activity->getId() . '/vo2max-info');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('This tool is not available for this activity.', (string) $this->Client->getResponse()->getContent());
    }

    public function testVo2maxInfoIsNotAvailableForAnActivityWithoutHeartRate(): void
    {
        $activity = $this->createTrainingForAccount($this->Account)
            ->setPulseAvg(150)
            ->setDistance(5.0);
        $this->getTrainingRepository()->save($activity);
        $this->assertGreaterThan(0.0, (float) $activity->getVO2max());
        $this->getEntityManager()->getConnection()->update($this->databasePrefix . 'training', [
            'pulse_avg' => null,
        ], [
            'id' => $this->idOf($activity),
        ]);
        $this->getEntityManager()->refresh($activity);
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->request('GET', '/activity/' . $activity->getId() . '/vo2max-info');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('This tool is not available for this activity.', (string) $this->Client->getResponse()->getContent());
    }

    public function testVo2maxInfoSupportsAnActivityWithoutElevation(): void
    {
        $activity = $this->createTrainingForAccount($this->Account)
            ->setPulseAvg(150)
            ->setDistance(5.0)
            ->setElevation(null);
        $this->getTrainingRepository()->save($activity);
        $db = $this->insertActivityWithoutRelatedData($activity);

        try {
            $this->loginClient($this->Client, $this->Account, 'default');
            $crawler = $this->Client->request('GET', '/activity/' . $activity->getId() . '/vo2max-info');

            $this->assertStatusCode(200, $this->Client);
            $this->assertStringContainsString('+0/-0', $crawler->filter('#main')->text());
        } finally {
            $this->deleteActivityWithoutRelatedData($db, $activity);
        }
    }

    public function testVo2maxInfoEscapesTheActivityTitle(): void
    {
        $title = '<img class="injected" src="title">';
        $activity = $this->createTrainingForAccount($this->Account)->setTitle($title)->setPulseAvg(150)->setDistance(5.0);
        $this->getTrainingRepository()->save($activity);
        $db = $this->insertActivityWithoutRelatedData($activity);
        $db->update($this->databasePrefix . 'training', [
            'title' => $title,
        ], [
            'id' => $this->idOf($activity),
        ]);

        try {
            $this->loginClient($this->Client, $this->Account, 'default');
            $crawler = $this->Client->request('GET', '/activity/' . $activity->getId() . '/vo2max-info');

            $this->assertStatusCode(200, $this->Client);
            $this->assertCount(0, $crawler->filter('img.injected'));
            $this->assertStringContainsString($title, $crawler->filter('h1')->text());
        } finally {
            $this->deleteActivityWithoutRelatedData($db, $activity);
        }
    }

    public function testSplitsInfoActionRequiresAuthentication(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);

        $this->request('GET', '/activity/' . $activity->getId() . '/splits-info');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testSplitsInfoActionRendersNotPossibleWhenNoLegacyTrackdataExists(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);
        $db = $this->insertActivityWithoutRelatedData($activity);

        try {
            $this->loginClient($this->Client, $this->Account, 'default');
            $this->request('GET', '/activity/' . $activity->getId() . '/splits-info');

            $this->assertStatusCode(200, $this->Client);
            $this->assertStringNotContainsString(
                'Failed to start the session',
                (string) $this->Client->getResponse()->getContent()
            );
        } finally {
            $this->deleteActivityWithoutRelatedData($db, $activity);
        }
    }

    public function testSplitsInfoUsesTheSubmittedDistanceAndRouteActivity(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);
        $id = $this->idOf($activity);
        $sportId = $this->idOf($activity->getSport());
        $accountId = $this->idOf($this->Account);
        /** @var Connection $db */
        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $db->beginTransaction();
        try {
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'account (id, username, mail) VALUES (?, ?, ?)',
                [$accountId, $this->Account->getUsername(), $this->Account->getMail()]
            );
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'sport (id, accountid, name) VALUES (?, ?, ?)',
                [$sportId, $accountId, 'Running']
            );
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'training (id, accountid, sportid, time, s, distance) VALUES (?, ?, ?, ?, 590, 2)',
                [$id, $accountId, $sportId, $activity->getTime()]
            );
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'trackdata (activityid, accountid, time, distance) VALUES (?, ?, ?, ?)',
                [$id, $accountId, '0|280|450|590', '0|1|1.5|2']
            );
            $db->commit();

            $this->loginClient($this->Client, $this->Account, 'default');
            $action = '/runalyze/activity/' . $id . '/splits-info';
            $url = 'https://example.test' . $action;
            $server = [
                'SCRIPT_NAME' => '/runalyze/index.php',
                'SCRIPT_FILENAME' => '/var/www/public/index.php',
                'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
            ];
            $initialPage = $this->Client->request('GET', $url, server: $server);
            $this->assertStatusCode(200, $this->Client);
            $this->assertSame('1', $initialPage->filter('#rounds-configurator input[name="distance"]')->attr('value'));
            $this->assertCount(1, $initialPage->filter('button[name="submit-calculated-laps"]'));
            $this->assertCount(1, $initialPage->filter('button[name="submit-manual-laps"]'));
            $this->assertCount(0, $initialPage->filter('#rounds-info-window[data-runalyze-tablesorter]'));

            $page = $this->Client->request('POST', $url . '?id=999', [
                'distance' => '1,5',
                'demanded-pace' => '5:00',
            ], server: $server);

            $this->assertStatusCode(200, $this->Client);
            $form = $page->filter('#rounds-configurator');
            $this->assertSame($action, $form->attr('action'));
            $this->assertSame((string) $id, $form->filter('input[name="id"]')->attr('value'));
            $this->assertSame('1.5', $form->filter('input[name="distance"]')->attr('value'));
            $this->assertSame('5:00', $form->filter('input[name="demanded-pace"]')->attr('value'));
            $this->assertStringContainsString('7:30', $page->filter('#rounds-info-window tbody tr')->first()->text());

            $sortForm = $page->filter('#rounds-sort');
            $this->assertSame($action, $sortForm->attr('action'));
            $this->assertSame('1.5', $sortForm->filter('input[name=distance]')->attr('value'));
            $this->assertSame('5:00', $sortForm->filter('input[name=demanded-pace]')->attr('value'));
            $sorted = $this->Client->request('POST', $url, [
                'distance' => '1.5',
                'demanded-pace' => '5:00',
                'lap-sort' => 'duration',
                'lap-ascending' => '1',
            ], server: $server);
            $this->assertStatusCode(200, $this->Client);
            $this->assertSame('2.', $sorted->filter('#rounds-info-window tbody tr td:first-child')->first()->text());
            $this->assertSame('Duration', $sorted->filter('#rounds-info-window th[aria-sort=ascending]')->text());
            $this->assertSame('1.5', $sorted->filter('#rounds-configurator input[name=distance]')->attr('value'));
            foreach (['lap-sort=unknown', 'lap-sort[]=duration', 'lap-ascending=bad'] as $invalid) {
                $this->Client->request('GET', $url . '?' . $invalid, server: $server);
                $this->assertStatusCode(400, $this->Client);
            }
        } finally {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            } else {
                $db->delete($this->databasePrefix . 'trackdata', [
                    'activityid' => $id,
                    'accountid' => $accountId,
                ]);
                $db->delete($this->databasePrefix . 'training', [
                    'id' => $id,
                    'accountid' => $accountId,
                ]);
                $db->delete($this->databasePrefix . 'sport', [
                    'id' => $sportId,
                    'accountid' => $accountId,
                ]);
                $db->delete($this->databasePrefix . 'account', [
                    'id' => $accountId,
                ]);
            }
        }
    }

    public function testElevationInfoActionRequiresAuthentication(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);

        $this->request('GET', '/activity/' . $activity->getId() . '/elevation-info');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testElevationInfoActionRendersNotPossibleWhenNoLegacyRouteExists(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);
        $db = $this->insertActivityWithoutRelatedData($activity);

        try {
            $this->loginClient($this->Client, $this->Account, 'default');
            $this->request('GET', '/activity/' . $activity->getId() . '/elevation-info');

            $this->assertStatusCode(200, $this->Client);
            $this->assertStringNotContainsString(
                'Failed to start the session',
                (string) $this->Client->getResponse()->getContent()
            );
        } finally {
            $this->deleteActivityWithoutRelatedData($db, $activity);
        }
    }

    public function testElevationInfoRendersDeclarativeAlgorithmComparison(): void
    {
        $entityManager = $this->getEntityManager();
        foreach ([
            ['general', 'DISTANCE_UNIT_SYSTEM', 'imperial'],
            ['activity-view', 'ELEVATION_METHOD', 'douglas-peucker'],
            ['activity-view', 'ELEVATION_TRESHOLD', '5'],
        ] as [$category, $key, $value]) {
            $entityManager->persist(new Conf()->setAccount($this->Account)->setCategory($category)->setKey($key)->setValue($value));
        }
        $entityManager->flush();
        $activity = $this->createTrainingForAccount($this->Account);
        $id = $this->idOf($activity);
        $sportId = $this->idOf($activity->getSport());
        $accountId = $this->idOf($this->Account);
        /** @var Connection $db */
        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $routeId = null;
        $db->beginTransaction();
        try {
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'account (id, username, mail) VALUES (?, ?, ?)',
                [$accountId, $this->Account->getUsername(), $this->Account->getMail()]
            );
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'sport (id, accountid, name) VALUES (?, ?, ?)',
                [$sportId, $accountId, 'Running']
            );
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'route (accountid, distance, elevations_original, elevations_corrected) VALUES (?, 2, ?, ?)',
                [$accountId, '10|20|30', '100|120|140']
            );
            $routeId = (int) $db->lastInsertId();
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'training (id, accountid, sportid, time, s, distance, routeid) VALUES (?, ?, ?, ?, 1800, 2, ?)',
                [$id, $accountId, $sportId, $activity->getTime(), $routeId]
            );
            $db->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'trackdata (activityid, accountid, time, distance) VALUES (?, ?, ?, ?)',
                [$id, $accountId, '0|900|1800', '0|1|2']
            );
            $db->commit();

            $this->loginClient($this->Client, $this->Account, 'default');
            $this->request('GET', '/activity/' . $id . '/elevation-info');

            $this->assertStatusCode(200, $this->Client);
            $html = (string) $this->Client->getResponse()->getContent();
            $this->assertStringContainsString('id="elevation-algorithms_' . $id . '"', $html);
            $this->assertStringContainsString('data-runalyze-chart=', $html);
            $this->assertStringNotContainsString('RunalyzePlot.preparePlot', $html);
            $this->assertSame(1, preg_match('/data-runalyze-chart="([^"]*)"/', $html, $matches));
            $spec = json_decode(html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true, flags: JSON_THROW_ON_ERROR);
            $this->assertCount(5, $spec['series']);
            $this->assertSame(['Elevation', 'Original data', 'Threshold', 'Douglas-Peucker', 'Reumann-Witkam'], array_column($spec['series'], 'name'));
            $crawler = $this->Client->getCrawler();
            $this->assertCount(4, $crawler->filter('#elevation-algorithm-table > div tbody tr'));
            $this->assertCount(4, $crawler->filter('#table-with-original-data tbody tr'));
            $this->assertCount(1, $crawler->filter('#elevation-algorithm-table > div td[aria-current="true"]'));
            $this->assertCount(1, $crawler->filter('#table-with-original-data td[aria-current="true"]'));
            $this->assertCount(1, $crawler->filter('#elevation-algorithm-table > div tbody tr:nth-child(3) td:nth-child(6)[aria-current="true"]'));
            $this->assertStringContainsString('131', $crawler->filter('#elevation-algorithm-table > div td[aria-current="true"]')->text());
            $this->assertStringContainsString('ft', $crawler->filter('#elevation-algorithm-table > div td[aria-current="true"]')->text());
            $this->assertSame(
                ['strategy=TerrainTiles', 'strategy=Geonames', 'strategy=none'],
                $crawler->filter('button[data-target="gps-results"][data-csrf-token]')->each(
                    static fn (Crawler $button): ?string => parse_url((string) $button->attr('data-runalyze-post-url'), PHP_URL_QUERY) ?: null
                )
            );
            $applyForm = $crawler->selectButton('apply data')->form();
            $this->assertSame('POST', $applyForm->getMethod());
            $this->assertStringEndsWith('activity/' . $id . '/use-calculated-elevation', $applyForm->getUri());
            $this->assertNotSame('', $applyForm->getValues()['_token']);

            $db->executeStatement(
                'UPDATE ' . $this->databasePrefix . 'route SET elevations_original = ?, elevations_corrected = ? WHERE id = ? AND accountid = ?',
                ['100||140', '', $routeId, $accountId]
            );
            $this->request('GET', '/activity/' . $id . '/elevation-info');
            $this->assertStatusCode(200, $this->Client);
            $lowestPoint = $this->Client->getCrawler()->filterXPath('//dt[text()="Lowest point"]/following-sibling::dd');
            $this->assertStringContainsString('328', $lowestPoint->text());

            $db->executeStatement(
                'UPDATE ' . $this->databasePrefix . 'route SET elevations_original = ?, elevations_corrected = ? WHERE id = ? AND accountid = ?',
                ['', '', $routeId, $accountId]
            );
            $this->request('GET', '/activity/' . $id . '/elevation-info');
            $this->assertStatusCode(200, $this->Client);
            $this->assertCount(0, $this->Client->getCrawler()->filter('#elevation-algorithm-table'));
        } finally {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            } else {
                $db->delete($this->databasePrefix . 'trackdata', [
                    'activityid' => $id,
                    'accountid' => $accountId,
                ]);
                $db->delete($this->databasePrefix . 'training', [
                    'id' => $id,
                    'accountid' => $accountId,
                ]);
                if ($routeId !== null) {
                    $db->delete($this->databasePrefix . 'route', [
                        'id' => $routeId,
                        'accountid' => $accountId,
                    ]);
                }
                $db->delete($this->databasePrefix . 'sport', [
                    'id' => $sportId,
                    'accountid' => $accountId,
                ]);
                $db->delete($this->databasePrefix . 'account', [
                    'id' => $accountId,
                ]);
            }
        }
    }

    private function elevationToken(): string
    {
        $account = $this->findExisting(Account::class, $this->idOf($this->Account));
        $activity = $this->createTrainingForAccount($account, route: new Route());
        $activity->getRoute()?->setGeohashes(['u1xjhxf507s1', 'u1xjhxf6b7s9']);
        $this->getTrainingRepository()
            ->save($activity);

        $crawler = $this->Client->request('GET', '/activity/' . $activity->getId() . '/edit');
        $this->assertStatusCode(200, $this->Client);

        return (string) $crawler->filter('button[data-runalyze-post-url$="/elevation-correction"]')->attr('data-csrf-token');
    }

    private function createTrainingWithCalculatedElevation(Account $account): Training
    {
        $activity = $this->createTrainingForAccount($account, route: new Route())
            ->setElevation(10);
        $activity->getRoute()?->setElevation(123);
        $this->getTrainingRepository()
            ->save($activity);

        return $activity;
    }

    private function assertElevation(int $expected, Training $activity): void
    {
        $this->getEntityManager()
            ->clear();
        $this->assertSame($expected, $this->getTrainingRepository()->find($activity->getId())?->getElevation());
    }

    public function testUseCalculatedElevationAppliesTheRouteElevationAndReturnsToTheElevationInfo(): void
    {
        $activity = $this->createTrainingWithCalculatedElevation($this->Account);
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('POST', '/activity/' . $activity->getId() . '/use-calculated-elevation', [
            '_token' => $this->elevationToken(),
        ]);

        $this->assertStatusCode(303, $this->Client);
        $this->assertSame('/activity/' . $activity->getId() . '/elevation-info', $this->Client->getResponse()->headers->get('Location'));
        $this->assertElevation(123, $activity);
    }

    public function testUseCalculatedElevationRejectsGetRequestsAndInvalidTokens(): void
    {
        $activity = $this->createTrainingWithCalculatedElevation($this->Account);
        $url = '/activity/' . $activity->getId() . '/use-calculated-elevation';
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->request('GET', '/activity/' . $activity->getId() . '/elevation-info?use-calculated-value=true');
        $this->request('GET', $url);
        $this->assertStatusCode(405, $this->Client);
        $this->Client->request('POST', $url);
        $this->assertStatusCode(403, $this->Client);
        $this->Client->request('POST', $url, [
            '_token' => 'invalid',
        ]);
        $this->assertStatusCode(403, $this->Client);

        $this->assertElevation(10, $activity);
    }

    public function testUseCalculatedElevationReturns404ForAMissingOrForeignActivity(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $activity = $this->createTrainingWithCalculatedElevation($otherAccount);
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->elevationToken();

        foreach (['999999999', $activity->getId()] as $id) {
            $this->Client->request('POST', '/activity/' . $id . '/use-calculated-elevation', [
                '_token' => $token,
            ]);
            $this->assertStatusCode(404, $this->Client);
        }

        $this->assertElevation(10, $activity);
    }

    public function testActivityToolsRejectMissingAndForeignActivities(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $activity = $this->createTrainingForAccount($otherAccount, isPublic: true);
        $db = $this->insertActivityWithoutRelatedData($activity);

        try {
            $this->loginClient($this->Client, $this->Account, 'default');
            foreach (['splits-info', 'elevation-info'] as $tool) {
                $this->request('GET', '/activity/999999999/' . $tool);
                $this->assertStatusCode(404, $this->Client);
                $this->request('GET', '/activity/' . $activity->getId() . '/' . $tool);
                $this->assertStatusCode(404, $this->Client);
            }
        } finally {
            $this->deleteActivityWithoutRelatedData($db, $activity);
        }
    }

    private function insertActivityWithoutRelatedData(Training $activity): Connection
    {
        /** @var Connection $db */
        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $db->transactional(function (Connection $connection) use ($activity): void {
            $connection->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'sport (id, accountid, name) VALUES (?, ?, ?)',
                [$activity->getSport()->getId(), $activity->getAccount()->getId(), 'Running']
            );
            $connection->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'training (id, accountid, sportid, time, s, distance, is_public) VALUES (?, ?, ?, ?, 1800, 5, ?)',
                [$activity->getId(), $activity->getAccount()->getId(), $activity->getSport()->getId(), $activity->getTime(), (int) $activity->isPublic()]
            );
        });

        return $db;
    }

    private function deleteActivityWithoutRelatedData(Connection $db, Training $activity): void
    {
        $db->delete($this->databasePrefix . 'training', [
            'id' => $activity->getId(),
            'accountid' => $activity->getAccount()->getId(),
        ]);
        $db->delete($this->databasePrefix . 'sport', [
            'id' => $activity->getSport()->getId(),
            'accountid' => $activity->getAccount()->getId(),
        ]);
    }

    public function testClimbScoreActionReturns404ForAnUnknownId(): void
    {
        $this->request('GET', '/activity/999999999/climb-score');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testClimbScoreActionRendersNotPossibleForAPublicActivityWithoutBeingLoggedIn(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, isPublic: true);

        $this->request('GET', '/activity/' . $activity->getId() . '/climb-score');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString(
            'Failed to start the session',
            (string) $this->Client->getResponse()
                ->getContent()
        );
    }

    public function testClimbScoreActionReturns404ForAPrivateActivityWithoutBeingLoggedIn(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, isPublic: false);

        $this->request('GET', '/activity/' . $activity->getId() . '/climb-score');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testClimbScoreActionReturns404ForAPrivateActivityBelongingToAnotherLoggedInAccount(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $activity = $this->createTrainingForAccount($otherAccount, isPublic: false);

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->request('GET', '/activity/' . $activity->getId() . '/climb-score');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testClimbScoreActionRendersNotPossibleForOwnActivityWithoutTrackdataOrRoute(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->request('GET', '/activity/' . $activity->getId() . '/climb-score');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString(
            'Failed to start the session',
            (string) $this->Client->getResponse()
                ->getContent()
        );
    }

    public function testClimbScoreShowsTheRecordedTrackAndElevation(): void
    {
        $route = new Route()
            ->setAccount($this->Account)
            ->setElevationsCorrected([100, 100, 125, 150, 175, 200]);
        $activity = $this->createTrainingForAccount($this->Account, route: $route);
        $activity->setDistance(0.625);
        $trackdata = new Trackdata()
            ->setAccount($this->Account)
            ->setActivity($activity)
            ->setTime([0, 10, 25, 45, 70, 100])
            ->setDistance([0.0, 0.125, 0.25, 0.375, 0.5, 0.625]);
        $activity->setTrackdata($trackdata);
        $this->getEntityManager()->persist($trackdata);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->request('GET', '/activity/' . $activity->getId() . '/climb-score');

        $this->assertStatusCode(200, $this->Client);
        $data = json_decode((string) $page->filter('[data-runalyze-climb-score]')->attr('data-runalyze-climb-score'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertEquals([0, 10, 25, 45, 70, 100], $data['time']);
        $this->assertEquals([0, 0.125, 0.25, 0.375, 0.5, 0.625], $data['distance']);
        $this->assertEquals([100, 100, 125, 150, 175, 200], $data['elevation']);
        $this->assertSame('3.2', $page->filter('#hill-score-progress')->attr('aria-valuenow'));
        $this->assertSame('100', $page->filter('[data-climb-ratio]')->attr('value'));
        $this->assertCount(1, $data['climbs']);
        $this->assertSame(0, $data['climbs'][0]['indexStart']);
        $this->assertSame(3, $data['climbs'][0]['indexEnd']);
        $this->assertSame('4', $data['climbs'][0]['category']);
    }
}
