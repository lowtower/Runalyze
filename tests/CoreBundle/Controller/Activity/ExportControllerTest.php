<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller\Activity;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\Bundle\CoreBundle\Component\Account\Registration;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\File\Types as FileTypes;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\Types;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Runalyze\Util\LocalTime;
use SimpleXMLElement;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class ExportControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    private string $databasePrefix;

    protected function setUp(): void
    {
        parent::setUp();

        $this->databasePrefix = (string) self::getContainer()->getParameter('database_prefix.unittest');

        $this->Account = $this->registerUniqueAccount();
    }

    private function registerUniqueAccount(): Account
    {
        $account = new Account(1_700_000_000)
            ->setUsername('export_test_' . uniqid('', true))
            ->setMail('export_test_' . uniqid('', true) . '@example.test');

        /** @var UserPasswordHasherInterface $passwordEncoder */
        $passwordEncoder = self::getContainer()->get('security.user_password_hasher');

        $registration = self::getContainer()->get(Registration::class);
        $registration->setAccount($account);

        $account->setPassword($passwordEncoder->hashPassword($account, 'irrelevant-for-this-test'));
        $registeredAccount = $registration->registerAccount();

        return $this->getEntityManager()
            ->getRepository(Account::class)->find($registeredAccount->getId());
    }

    public function testExporterExportActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/activity/1/export/social/1');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testFileExportActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/activity/1/export/file/1');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testExporterExportActionReturnsEmptyResponseForAnInvalidTypeId(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/1/export/social/0');

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('', $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString(
            'Failed to start the session',
            $this->Client->getResponse()
                ->getContent()
        );
    }

    public function testFileExportActionReturnsEmptyResponseForAnInvalidTypeId(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/1/export/file/0');

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('', $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString(
            'Failed to start the session',
            $this->Client->getResponse()
                ->getContent()
        );
    }

    public function testFitlogDownloadUsesTheAccountAndLocalActivityTimeInItsFilename(): void
    {
        $accountId = $this->Account->getId();
        $this->Account->setName('Private account name');
        $this->getEntityManager()->flush();

        $activityId = 2301;
        $sportId = 2302;
        $timestamp = LocalTime::fromString('2025-02-10 12:34:00')->getTimestamp();

        $db = $this->insertExportFixture($accountId, $activityId, $sportId, $timestamp);

        try {
            $this->loginClient($this->Client, $this->Account, 'default');
            $this->Client->request('GET', '/activity/' . $activityId . '/export/file/' . FileTypes::FITLOG);

            $this->assertStatusCode(200, $this->Client);
            $response = $this->Client->getResponse();
            $this->assertSame('application/fitlog+xml', $response->headers->get('Content-Type'));
            $this->assertSame(
                'attachment; filename=' . $accountId . '-Activity_2025-02-10_12-34_' . $activityId . '.fitlog',
                $response->headers->get('Content-Disposition')
            );
            $this->assertStringContainsString('TotalMeters="5000"', (string) $response->getContent());
            $this->assertStringNotContainsString('Private account name', (string) $response->getContent());
        } finally {
            $this->deleteExportFixture($db, $accountId, $activityId, $sportId);
        }
    }

    public function testAllFileDownloadsContainTrackData(): void
    {
        $accountId = $this->Account->getId();
        $activityId = 2301;
        $sportId = 2302;
        $routeId = null;
        $username = $this->Account->getUsername();
        $mail = $this->Account->getMail();
        $db = $this->insertExportFixture($accountId, $activityId, $sportId, time());

        try {
            $routeId = $db->transactional(function (Connection $connection) use ($accountId, $activityId, $username, $mail): int {
                $connection->executeStatement(
                    'INSERT INTO ' . $this->databasePrefix . 'account (id, username, mail) VALUES (?, ?, ?)',
                    [$accountId, $username, $mail]
                );
                $connection->executeStatement(
                    'INSERT INTO ' . $this->databasePrefix . 'route (accountid, distance, geohashes, elevations_original) VALUES (?, 5, ?, ?)',
                    [$accountId, 'u0v90mey4wr9|u0v90rp9092c|u0v90xh7kdtg', '100|105|110']
                );
                $routeId = (int) $connection->lastInsertId();
                $connection->executeStatement(
                    'UPDATE ' . $this->databasePrefix . 'training SET routeid = ? WHERE id = ? AND accountid = ?',
                    [$routeId, $activityId, $accountId]
                );
                $connection->executeStatement(
                    'INSERT INTO ' . $this->databasePrefix . 'trackdata (activityid, accountid, time, distance, heartrate) VALUES (?, ?, ?, ?, ?)',
                    [$activityId, $accountId, '0|900|1800', '0|2.5|5', '120|130|140']
                );

                return $routeId;
            });
            $this->loginClient($this->Client, $this->Account, 'default');

            foreach ([
                FileTypes::TCX => 'TrainingCenterDatabase',
                FileTypes::GPX => 'gpx',
                FileTypes::KML => 'kml',
                FileTypes::FITLOG => 'FitnessWorkbook',
            ] as $type => $root) {
                $this->Client->request('GET', '/activity/' . $activityId . '/export/file/' . $type);
                $this->assertStatusCode(200, $this->Client);
                $response = $this->Client->getResponse();
                $content = (string) $response->getContent();

                $this->assertStringStartsWith('attachment;', (string) $response->headers->get('Content-Disposition'));
                $this->assertSame($root, new SimpleXMLElement($content)->getName());
                $this->assertStringContainsString(match ($type) {
                    FileTypes::TCX => '<Trackpoint>',
                    FileTypes::GPX => '<trkpt',
                    FileTypes::KML => '<coordinates>',
                    default => '<pt ',
                }, $content);
            }
        } finally {
            $db->delete($this->databasePrefix . 'trackdata', [
                'activityid' => $activityId,
                'accountid' => $accountId,
            ]);
            $this->deleteExportFixture($db, $accountId, $activityId, $sportId);
            if ($routeId !== null) {
                $db->delete($this->databasePrefix . 'route', [
                    'id' => $routeId,
                    'accountid' => $accountId,
                ]);
                $db->delete($this->databasePrefix . 'account', [
                    'id' => $accountId,
                    'username' => $username,
                ]);
            }
        }
    }

    #[DataProvider('embedVariants')]
    public function testEmbedUrlsUseTheSymfonyRequestContext(int $typeId, bool $isPublic, string $host): void
    {
        $accountId = $this->Account->getId();
        $activityId = 2301;
        $sportId = 2302;
        $db = $this->insertExportFixture($accountId, $activityId, $sportId, time(), $isPublic);

        try {
            $this->loginClient($this->Client, $this->Account, 'default');
            $base = 'https://' . $host . '/runalyze';
            $crawler = $this->Client->request('GET', $base . '/activity/' . $activityId . '/export/social/' . $typeId, server: [
                'SCRIPT_NAME' => '/runalyze/index.php',
                'SCRIPT_FILENAME' => '/var/www/public/index.php',
            ]);

            $this->assertStatusCode(200, $this->Client);
            $activityUrl = $base . '/shared/' . base_convert((string) $activityId, 10, 35);
            if ($typeId === Types::IFRAME) {
                $this->assertSame($activityUrl . '?mode=iframe&utm_medium=referral&utm_source=iframe', $crawler->filter('iframe')->attr('src'));
                $this->assertSame('500', $crawler->filter('iframe')->attr('width'));
                $this->assertSame('500', $crawler->filter('iframe')->attr('height'));
                if ($host === 'localhost') {
                    $this->assertStringContainsString('Only people in your local network', $crawler->text());
                } else {
                    $this->assertStringNotContainsString('Only people in your local network', $crawler->text());
                }
            } elseif ($isPublic && $host !== 'localhost') {
                $this->assertSame($activityUrl . '?utm_medium=referral&utm_source=sharehtml', $crawler->filter('a.runalyze-emb-share')->attr('href'));
            } else {
                $this->assertCount(0, $crawler->filter('a.runalyze-emb-share'));
            }

            $this->assertCount(1, $crawler->filter('textarea[name="code"]'));
        } finally {
            $this->deleteExportFixture($db, $accountId, $activityId, $sportId);
        }
    }

    public function testWidgetDimensionsUseValidatedRequestParameters(): void
    {
        $accountId = $this->Account->getId();
        $activityId = 2301;
        $sportId = 2302;
        $db = $this->insertExportFixture($accountId, $activityId, $sportId, time(), true);

        try {
            $this->loginClient($this->Client, $this->Account, 'default');
            $url = '/activity/' . $activityId . '/export/social/' . Types::IFRAME;

            foreach ([
                ['GET', '?width=320&height=480', [], '320', '480'],
                ['GET', '?width=199&height[]=480', [], '500', '500'],
                ['POST', '', [
                    'width' => '600',
                    'height' => '200',
                ], '600', '200'],
                ['POST', '', [
                    'width' => 'invalid',
                    'height' => '601',
                ], '500', '500'],
            ] as [$method, $query, $parameters, $width, $height]) {
                $crawler = $this->Client->request($method, $url . $query, $parameters);
                $this->assertStatusCode(200, $this->Client);
                $this->assertSame($width, $crawler->filter('iframe')->attr('width'));
                $this->assertSame($height, $crawler->filter('iframe')->attr('height'));
                $this->assertSame($width, $crawler->filter('input[name="width"]')->attr('value'));
                $this->assertSame($height, $crawler->filter('input[name="height"]')->attr('value'));
                $this->assertStringContainsString('width="' . $width . '" height="' . $height . '"', $crawler->filter('textarea[name="code"]')->text());
            }
        } finally {
            $this->deleteExportFixture($db, $accountId, $activityId, $sportId);
        }
    }

    public function testHtmlSnippetEscapesSportNameInCodeAndPreview(): void
    {
        $accountId = $this->Account->getId();
        $activityId = 2301;
        $sportId = 2302;
        $db = $this->insertExportFixture($accountId, $activityId, $sportId, time());
        $sportName = 'Run & <img src=x onerror=alert(1)>';

        try {
            $db->update($this->databasePrefix . 'sport', [
                'name' => $sportName,
            ], [
                'id' => $sportId,
                'accountid' => $accountId,
            ]);
            $this->loginClient($this->Client, $this->Account, 'default');
            $crawler = $this->Client->request('GET', '/activity/' . $activityId . '/export/social/' . Types::HTML);
            $this->assertStatusCode(200, $this->Client);
            $this->assertStringContainsString($sportName, $crawler->filter('.runalyze-emb strong')->text());
            $this->assertCount(0, $crawler->filter('.runalyze-emb img'));
            $this->assertStringContainsString('Run &amp; &lt;img src=x onerror=alert(1)&gt;', $crawler->filter('textarea[name="code"]')->text());
            $this->assertCount(0, $crawler->filter('a.runalyze-emb-share'));
        } finally {
            $this->deleteExportFixture($db, $accountId, $activityId, $sportId);
        }
    }

    public function testExportsDoNotReadAnotherAccountsActivity(): void
    {
        $owner = $this->registerUniqueAccount();
        $accountId = $owner->getId();
        $activityId = 2301;
        $sportId = 2302;
        $db = $this->insertExportFixture($accountId, $activityId, $sportId, time(), true);

        try {
            $this->loginClient($this->Client, $this->Account, 'default');
            $this->Client->request('GET', '/activity/' . $activityId . '/export/file/' . FileTypes::FITLOG);
            $this->assertStatusCode(404, $this->Client);
            $this->Client->request('GET', '/activity/' . $activityId . '/export/social/' . Types::HTML);
            $this->assertStatusCode(404, $this->Client);
        } finally {
            $this->deleteExportFixture($db, $accountId, $activityId, $sportId);
        }
    }

    private function insertExportFixture(int $accountId, int $activityId, int $sportId, int $timestamp, bool $isPublic = false): Connection
    {
        /** @var Connection $db */
        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $db->transactional(function (Connection $connection) use ($accountId, $activityId, $sportId, $timestamp, $isPublic): void {
            $connection->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'sport (id, accountid, name) VALUES (?, ?, ?)',
                [$sportId, $accountId, 'Running']
            );
            $connection->executeStatement(
                'INSERT INTO ' . $this->databasePrefix . 'training (id, accountid, sportid, time, s, distance, kcal, is_public) VALUES (?, ?, ?, ?, 1800, 5, 200, ?)',
                [$activityId, $accountId, $sportId, $timestamp, (int) $isPublic]
            );
        });

        return $db;
    }

    private function deleteExportFixture(Connection $db, int $accountId, int $activityId, int $sportId): void
    {
        $db->delete($this->databasePrefix . 'training', [
            'id' => $activityId,
            'accountid' => $accountId,
        ]);
        $db->delete($this->databasePrefix . 'sport', [
            'id' => $sportId,
            'accountid' => $accountId,
        ]);
    }

    /**
     * @return iterable<string, array{int, bool, string}>
     */
    public static function embedVariants(): iterable
    {
        yield 'public HTML' => [Types::HTML, true, 'example.test'];
        yield 'private HTML' => [Types::HTML, false, 'example.test'];
        yield 'HTML on localhost' => [Types::HTML, true, 'localhost'];
        yield 'widget on localhost' => [Types::IFRAME, true, 'localhost'];
        yield 'public widget' => [Types::IFRAME, true, 'example.test'];
    }

    public function testFormatsThatNeedMissingDataAreNotFound(): void
    {
        $accountId = $this->Account->getId();
        $activityId = 2301;
        $sportId = 2302;
        $db = $this->insertExportFixture($accountId, $activityId, $sportId, time());

        try {
            $this->loginClient($this->Client, $this->Account, 'default');

            foreach ([FileTypes::GPX, FileTypes::KML, FileTypes::TCX] as $type) {
                $this->Client->request('GET', '/activity/' . $activityId . '/export/file/' . $type);

                $this->assertStatusCode(404, $this->Client);
            }
        } finally {
            $this->deleteExportFixture($db, $accountId, $activityId, $sportId);
        }
    }
}
