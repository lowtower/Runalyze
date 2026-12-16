<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller;

use Cache;
use ConfigTabPlugins;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\Bundle\CoreBundle\Component\Account\Registration;
use Runalyze\Bundle\CoreBundle\Component\Dataset\LegacyMetadataCache;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Repository\ConfRepository;
use Runalyze\Bundle\CoreBundle\Services\LegacyPluginOutputRenderer;
use Runalyze\Bundle\CoreBundle\Services\PluginInstallationManager;
use Runalyze\Bundle\CoreBundle\Services\PluginSettingsProvider;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Runalyze\Dataset\Keys;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Process\Process;
use Twig\Environment;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class CallControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->registerUniqueAccount();
    }

    private function registerUniqueAccount(): Account
    {
        $account = new Account()
            ->setUsername('call_test_' . uniqid('', true))
            ->setMail('call_test_' . uniqid('', true) . '@example.test');

        /** @var UserPasswordHasherInterface $passwordEncoder */
        $passwordEncoder = self::getContainer()->get('security.user_password_hasher');

        $registration = new Registration($this->getEntityManager(), $passwordEncoder, new \Runalyze\Tests\Fake\FakeTranslator());
        $registration->setAccount($account);

        $account->setPassword($passwordEncoder->hashPassword($account, 'irrelevant-for-this-test'));
        $registeredAccount = $registration->registerAccount();

        return $this->getEntityManager()
            ->getRepository(Account::class)->find($registeredAccount->getId());
    }

    public function testDataBrowserActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/call/call.DataBrowser.display.php');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testDataBrowserActionRendersForAuthenticatedUserWithoutLeakingASessionException(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/call/call.DataBrowser.display.php');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString(
            'Failed to start the session',
            (string) $this->Client->getResponse()
                ->getContent()
        );
    }

    public function testDataBrowserActionRendersTheTwigTemplate(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/databrowser');

        $this->assertStatusCode(200, $this->Client);

        $content = (string) $this->Client->getResponse()->getContent();

        $this->assertStringContainsString('id="data-browser-calendar"', $content);
        $this->assertStringContainsString('id="data-browser-container"', $content);
        $this->assertStringContainsString('zebra-style', $content);
        $this->assertStringContainsString('id="calendar-start"', $content);
        $this->assertStringContainsString('id="direct-timerange"', $content);
    }

    public function testDataBrowserAndDashboardRenderOwnedActivitiesWithoutLegacyFrontend(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $entityManager = $this->getEntityManager();
        $account = $entityManager->find(Account::class, $this->Account->getId());
        $this->assertInstanceOf(Account::class, $account);

        $configuration = self::getContainer()->get(ConfRepository::class);
        $configuration->updateOrInsert($account, 'general', 'WEEK_START', '0');
        $configuration->updateOrInsert($account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $configuration->updateOrInsert($account, 'general', 'HEART_RATE_UNIT', 'bpm');

        $script = <<<'PHP_WRAP'
        use App\Kernel;
        use PHPUnit\Framework\Assert;
        use Runalyze\Bundle\CoreBundle\Entity\Account;
        use Runalyze\Profile\Sport\SportProfile;
        use Runalyze\Translation\TranslatorRegistry;
        use Symfony\Component\Dotenv\Dotenv;

        require 'vendor/autoload.php';
        new Dotenv()->bootEnv('.env');

        $assertCold = static function (): void {
            Assert::assertFalse(defined('RUNALYZE'));
            Assert::assertFalse(defined('FRONTEND_PATH'));
            Assert::assertFalse(defined('PREFIX'));
            Assert::assertFalse(defined('DAY_IN_S'));
            Assert::assertFalse(TranslatorRegistry::has());
        };

        $assertCold();
        $kernel = new Kernel('test', true);
        $kernel->boot();

        try {
            $container = $kernel->getContainer()->get('test.service_container');
            $account = $container->get('doctrine')->getRepository(Account::class)->find((int) $argv[1]);
            Assert::assertInstanceOf(Account::class, $account);
            $client = $container->get('test.client');
            $client->disableReboot();
            $client->catchExceptions(false);
            $client->loginUser($account, 'default');
            $assertCold();

            $db = $container->get('doctrine.dbal.unittest_connection');
            $prefix = $container->getParameter('database_prefix.unittest');
            $db->beginTransaction();

            try {
                $sport = 'INSERT INTO `' . $prefix . 'sport` (`accountid`, `name`, `short`, `distances`, `internal_sport_id`) VALUES (?, ?, 0, 1, ?)';
                $db->executeStatement($sport, [$account->getId(), 'Running', SportProfile::RUNNING]);
                $sportId = (int) $db->lastInsertId();
                $db->executeStatement($sport, [(int) $argv[2], 'Running', SportProfile::RUNNING]);
                $foreignSportId = (int) $db->lastInsertId();

                $training = 'INSERT INTO `' . $prefix . 'training` (`accountid`, `sportid`, `time`, `s`, `distance`, `title`, `pulse_avg`, `is_public`) VALUES (?, ?, ?, 3600, ?, ?, ?, ?)';
                $time = strtotime('2025-01-08 12:00:00 UTC');
                $db->executeStatement($training, [$account->getId(), $sportId, $time, 12.34, 'Cold browser run', 145, 1]);
                $activityId = (int) $db->lastInsertId();
                $db->executeStatement($training, [(int) $argv[2], $foreignSportId, $time, 98.76, 'Foreign browser run', 155, 0]);
                $foreignActivityId = (int) $db->lastInsertId();

                $start = strtotime('2025-01-05 UTC');
                $end = strtotime('2025-01-11 23:59:50 UTC');
                $query = '?start=' . $start . '&end=' . $end;

                foreach (['/databrowser', '/call/call.DataBrowser.display.php'] as $path) {
                    $page = $path === '/databrowser'
                        ? $client->request('GET', $path . $query)
                        : $client->xmlHttpRequest('GET', $path . $query);
                    Assert::assertSame(200, $client->getResponse()->getStatusCode());
                    Assert::assertCount(1, $page->filter('#data-browser-container'));
                    Assert::assertSame((string) ($start * 1000), $page->filter('#calendar-start')->attr('value'));
                    Assert::assertSame((string) ($end * 1000), $page->filter('#calendar-end')->attr('value'));
                    Assert::assertCount(1, $page->filter('#data-browser-container tr.training'));
                    $row = $page->filter('#training_' . $activityId);
                    Assert::assertCount(1, $row);
                    Assert::assertStringContainsString('Cold browser run', $row->text());
                    Assert::assertStringContainsString('145', $row->text());
                    Assert::assertStringContainsString('bpm', $row->text());
                    Assert::assertCount(0, $page->filter('#training_' . $foreignActivityId));
                    Assert::assertStringNotContainsString('Foreign browser run', $page->filter('#data-browser-container')->text());
                    Assert::assertCount(1, $page->filter('#data-browser-container tr.no-zebra'));
                    Assert::assertSame('call/call.DataBrowser.display.php' . $query, $page->filter('.panel-heading h1 a[rel="week-link"]')->attr('href'));
                    $assertCold();
                }

                foreach (['/dashboard', '/', '/index.php'] as $path) {
                    $page = $path === '/dashboard'
                        ? $client->request('GET', $path . $query)
                        : $client->xmlHttpRequest('GET', $path . $query);
                    Assert::assertSame(200, $client->getResponse()->getStatusCode());
                    Assert::assertCount(1, $page->filter('#data-browser-container #training_' . $activityId));
                    Assert::assertCount(0, $page->filter('#data-browser-container #training_' . $foreignActivityId));
                    Assert::assertCount(1, $page->filter('#panels #sports_3'));
                    Assert::assertCount(1, $page->filter('#statistics-inner .summary-month'));
                    Assert::assertCount($path === '/dashboard' ? 1 : 0, $page->filter('#headline'));
                    $assertCold();
                }

                $page = $client->request('GET', '/dashboard' . $query . '&id=' . $activityId);
                Assert::assertSame(200, $client->getResponse()->getStatusCode());
                Assert::assertStringContainsString('Cold browser run', $page->filter('#statistics-inner > .panel-heading h1')->text());
                Assert::assertStringNotContainsString('Foreign browser run', $page->filter('#statistics-inner')->text());
                $assertCold();

                $client->catchExceptions(true);
                $client->request('GET', '/dashboard' . $query . '&id=' . $foreignActivityId);
                Assert::assertSame(404, $client->getResponse()->getStatusCode());
                $assertCold();
            } finally {
                $db->rollBack();
            }
        } finally {
            $kernel->shutdown();
        }

        echo 'Data browser and dashboard routes without legacy bootstrap passed.';
        PHP_WRAP;

        $process = new Process([
            PHP_BINARY,
            '-d',
            'display_errors=stderr',
            '-r',
            $script,
            (string) $account->getId(),
            (string) $otherAccount->getId(),
        ], dirname(__DIR__, 3), [
            'APP_ENV' => 'test',
            'APP_DEBUG' => '1',
            'TEST_SQLITE_PATH' => (string) $entityManager->getConnection()->getParams()['path'],
            'XDEBUG_MODE' => 'off',
        ]);
        $process->mustRun();
        $this->assertSame('Data browser and dashboard routes without legacy bootstrap passed.', $process->getOutput());
    }

    #[DataProvider('athletePageVisibility')]
    public function testDataBrowserAthleteLinkUsesTheAccountsPrivacySetting(bool $isPublic): void
    {
        self::getContainer()->get(ConfRepository::class)->updateOrInsert(
            $this->Account,
            'privacy',
            'TRAINING_LIST_PUBLIC',
            $isPublic ? 'true' : 'false'
        );
        $this->loginClient($this->Client, $this->Account, 'default');
        $page = $this->Client->request('GET', '/runalyze/databrowser', server: [
            'SCRIPT_NAME' => '/runalyze/index.php',
            'SCRIPT_FILENAME' => '/var/www/public/index.php',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $link = $page->filter('.panel-menu a')->reduce(static fn ($link): bool => $link->filter('i.fa-address-card')->count() === 1);
        $this->assertCount(1, $link);
        if ($isPublic) {
            $this->assertSame('/runalyze/athlete/' . $this->Account->getUsername(), $link->attr('href'));
            $this->assertSame('_blank', $link->attr('target'));
        } else {
            $this->assertSame('/runalyze/settings/privacy', $link->attr('href'));
            $this->assertSame('window', $link->attr('class'));
        }
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function athletePageVisibility(): iterable
    {
        yield 'public profile' => [true];
        yield 'privacy settings link' => [false];
    }

    #[DataProvider('datasetPages')]
    public function testDatasetShareLinksUseThePublicRoute(string $method, string $path): void
    {
        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $db);
        $accountId = $this->Account->getId();
        $sportId = 2302;
        $publicId = 2303;
        $privateId = 2304;
        $time = gmmktime(12, 0, 0, 6, 1, 2022);
        // Both DBAL search and legacy dataset rendering must see the committed fixtures.
        $db->transactional(static function (Connection $db) use ($accountId, $sportId, $publicId, $privateId, $time): void {
            $db->executeStatement('INSERT INTO ' . PREFIX . 'sport (id, accountid, name) VALUES (?, ?, ?)', [$sportId, $accountId, 'Running']);
            $dataset = 'INSERT INTO ' . PREFIX . 'dataset (keyid, accountid, position) VALUES (?, ?, ?)';
            $db->executeStatement($dataset, [Keys::SHARED_LINK, $accountId, 1]);
            $db->executeStatement($dataset, [Keys::SETTING, $accountId, 2]);

            $training = 'INSERT INTO ' . PREFIX . 'training (id, accountid, sportid, time, s, distance, is_public) VALUES (?, ?, ?, ?, 1800, 5, ?)';
            $db->executeStatement($training, [$publicId, $accountId, $sportId, $time, 1]);
            $db->executeStatement($training, [$privateId, $accountId, $sportId, $time, 0]);
        });

        try {
            LegacyMetadataCache::shared()->clearTable('sport');
            Cache::delete('training' . $publicId);
            Cache::delete('training' . $privateId);

            $this->loginClient($this->Client, $this->Account, 'default');
            $base = 'https://example.test/runalyze';
            $frontController = $path === '/index.php' ? 'app.php' : 'index.php';
            $page = $this->Client->request($method, $base . $path . '?start=' . ($time - 86400) . '&end=' . ($time + 86400), [
                'resultsPerPage' => 10,
                'page' => 1,
            ], server: [
                'SCRIPT_NAME' => '/runalyze/' . $frontController,
                'SCRIPT_FILENAME' => '/var/www/public/' . $frontController,
                'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
            ]);

            $this->assertStatusCode(200, $this->Client);
            $this->assertCount(1, $page->filter('[data-action="privacy"][data-activityid="' . $publicId . '"]'));
            $this->assertCount(1, $page->filter('[data-action="privacy"][data-activityid="' . $privateId . '"]'));
            $publicUrl = $base . '/shared/' . base_convert((string) $publicId, 10, 35);
            $privateUrl = $base . '/shared/' . base_convert((string) $privateId, 10, 35);
            $this->assertCount(2, $page->filter('a[href="' . $publicUrl . '"][target="_blank"]'));
            $publicMenuLink = $page->filter('.inline-menu a[href="' . $publicUrl . '"][data-runalyze-stop-propagation][target="_blank"]');
            $this->assertCount(1, $publicMenuLink);
            $this->assertNull($publicMenuLink->attr('onclick'));
            $this->assertCount(0, $page->filter('a[href="' . $privateUrl . '"]'));
        } finally {
            try {
                $db->transactional(static function (Connection $db) use ($accountId, $sportId, $publicId, $privateId): void {
                    $db->executeStatement('DELETE FROM ' . PREFIX . 'training WHERE accountid = ? AND id IN (?, ?)', [$accountId, $publicId, $privateId]);
                    $db->executeStatement('DELETE FROM ' . PREFIX . 'dataset WHERE accountid = ? AND keyid IN (?, ?)', [$accountId, Keys::SHARED_LINK, Keys::SETTING]);
                    $db->executeStatement('DELETE FROM ' . PREFIX . 'sport WHERE accountid = ? AND id = ?', [$accountId, $sportId]);
                });
            } finally {
                LegacyMetadataCache::shared()->clearTable('sport');
                Cache::delete('training' . $publicId);
                Cache::delete('training' . $privateId);
            }
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function datasetPages(): iterable
    {
        yield 'activity browser' => ['GET', '/databrowser'];
        yield 'legacy activity browser route' => ['GET', '/call/call.DataBrowser.display.php'];
        yield 'dashboard' => ['GET', '/dashboard'];
        yield 'legacy dashboard fragment' => ['GET', '/index.php'];
        yield 'search results' => ['POST', '/my/search'];
    }

    public function testRetiredPngExportRouteIsNotAvailable(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('POST', '/call/savePng.php');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testWindowConfigActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/settings');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testWindowConfigActionRendersTheConfigTabsForAuthenticatedUser(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/settings');

        $this->assertStatusCode(200, $this->Client);

        $content = (string) $this->Client->getResponse()->getContent();

        $this->assertStringContainsString('<template data-runalyze-command="reset-overlay-classes"></template>', $content);
        $this->assertStringNotContainsString('Runalyze.Overlay.removeClasses();', $content);
        $this->assertStringContainsString('id="headline"', $content);
        $page = new Crawler($content);
        $form = $page->filter('#config-tabs form#config_tab_general');
        $this->assertCount(1, $form);
        $this->assertSame('settings?key=config_tab_general&form=true', $form->attr('action'));
        $this->assertSame('post', $form->attr('method'));
        $this->assertSame('ajax no-automatic-reload', $form->attr('class'));
        $this->assertCount(1, $form->filter('input[name="configTabKey"][value="config_tab_general"]'));
        $this->assertCount(1, $form->filter('input[name="_token"]'));
        $this->assertCount(1, $form->filter('input[name="submit"][type="submit"]'));
        $this->assertCount(8, $form->filter('legend[data-runalyze-fieldset-exclusive]'));
        $this->assertCount(7, $form->filter('fieldset.collapsed'));
        $this->assertCount(1, $form->filter('legend button[aria-expanded="true"]'));
        $this->assertSame(array_map(static fn (int $index): string => '_legend_' . $index, range(0, 7)), $form->filter('fieldset')->each(
            static fn (Crawler $fieldset): ?string => $fieldset->attr('id')
        ));
        $this->assertCount(1, $form->filter('input[name="TRAINING_MAP_SHOW_FIRST_sent"][value="true"]'));
        $this->assertCount(0, $page->filter('#submit-info'));
    }

    public function testGeneralSettingsAndSumChartsDoNotInitializeLegacyFrontend(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $account = $this->getEntityManager()->find(Account::class, $this->Account->getId());
        $this->assertInstanceOf(Account::class, $account);
        $this->Account = $account;

        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $repository->updateOrInsert($account, 'design', 'DESIGN_BG_FILE', 'runalyze.jpg');
        $repository->updateOrInsert($account, 'data-browser', 'DB_DISPLAY_MODE', 'week');
        $repository->updateOrInsert($account, 'activity-view', 'ELEVATION_TRESHOLD', '3');
        $repository->updateOrInsert($account, 'vo2max', 'VO2MAX_DAYS', '30');
        $repository->updateOrInsert($account, 'trimp', 'ATL_DAYS', '7');
        $repository->updateOrInsert($account, 'data', 'VO2MAX_FORM', '42');
        $repository->updateOrInsert($account, 'data', 'BASIC_ENDURANCE', '85');
        $repository->updateOrInsert($account, 'data', 'MAX_CTL', '45');
        $repository->updateOrInsert($account, 'data', 'MAX_ATL', '67');
        $repository->updateOrInsert($account, 'data', 'MAX_TRIMP', '123');
        $repository->updateOrInsert($otherAccount, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $repository->updateOrInsert($otherAccount, 'data', 'VO2MAX_FORM', '77');
        $repository->updateOrInsert($otherAccount, 'data', 'MAX_CTL', '88');

        $script = <<<'PHP_WRAP'
        use App\Kernel;
        use PHPUnit\Framework\Assert;
        use Runalyze\Bundle\CoreBundle\Entity\Account;
        use Runalyze\Translation\TranslatorRegistry;
        use Symfony\Component\Dotenv\Dotenv;
        
        require 'vendor/autoload.php';
        new Dotenv()->bootEnv('.env');
        
        $assertCold = static function (): void {
            Assert::assertFalse(defined('RUNALYZE'));
            Assert::assertFalse(defined('FRONTEND_PATH'));
            Assert::assertFalse(defined('PREFIX'));
            Assert::assertFalse(TranslatorRegistry::has());
        };
        
        $assertCold();
        $kernel = new Kernel('test', true);
        $kernel->boot();
        
        try {
            $container = $kernel->getContainer()->get('test.service_container');
            $account = $container->get('doctrine')->getRepository(Account::class)->find((int) $argv[1]);
            Assert::assertInstanceOf(Account::class, $account);
            $client = $container->get('test.client');
            $client->disableReboot();
            $client->catchExceptions(false);
            $client->loginUser($account, 'default');
            $assertCold();
        
            $page = $client->request('GET', '/call/window.plotSumData.php');
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertStringContainsString('Monthly chart:', $page->filter('.panel-heading h1')->text());
            Assert::assertGreaterThan(0, $page->filter('.panel-menu li.active')->count());
            $assertCold();
        
            $page = $client->xmlHttpRequest('GET', '/call/window.plotSumData.php?type=week');
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertStringContainsString('Weekly chart:', $page->filter('.panel-heading h1')->text());
            Assert::assertGreaterThan(0, $page->filter('.panel-menu li.active')->count());
            $assertCold();
        
            $page = $client->request('GET', '/settings?key=config_tab_general&external=true');
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertCount(1, $page->filter('#headline'));
            Assert::assertCount(8, $page->filter('#config-tabs form#config_tab_general fieldset'));
            $assertCold();
        
            $page = $client->xmlHttpRequest('GET', '/settings?key=config_tab_general');
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertCount(8, $page->filter('form#config_tab_general fieldset'));
            Assert::assertSame('metric', $page->filter('select[name="DISTANCE_UNIT_SYSTEM"] option[selected]')->attr('value'));
            $token = (string) $page->filter('form#config_tab_general input[name="_token"]')->attr('value');
            Assert::assertNotSame('', $token);
            $assertCold();
        
            $settings = [
                '_token' => $token,
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
                'DESIGN_BG_FILE' => 'leer.png',
                'DB_DISPLAY_MODE' => 'month',
                'ELEVATION_TRESHOLD' => '5',
                'VO2MAX_DAYS' => '31',
                'ATL_DAYS' => '5',
            ];
            $page = $client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertSame('imperial', $page->filter('select[name="DISTANCE_UNIT_SYSTEM"] option[selected]')->attr('value'));
            Assert::assertCount(2, $page->filter('#submit-info .warning'));
            Assert::assertCount(4, $page->filter('#submit-info .info'));
            Assert::assertCount(1, $page->filter('template[data-runalyze-command="set-background-image"]'));
            Assert::assertCount(1, $page->filter('template[data-runalyze-command="change-data-browser-range"]'));
            $assertCold();
        
            $page = $client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertCount(0, $page->filter('#submit-info .warning, #submit-info .info'));
            Assert::assertCount(0, $page->filter('template[data-runalyze-command="set-background-image"], template[data-runalyze-command="change-data-browser-range"]'));
            $assertCold();
        } finally {
            $kernel->shutdown();
        }
        
        echo 'Settings and sum charts without legacy bootstrap passed.';
        PHP_WRAP;

        $process = new Process([
            PHP_BINARY,
            '-d',
            'display_errors=stderr',
            '-r',
            $script,
            (string) $account->getId(),
        ], dirname(__DIR__, 3), [
            'APP_ENV' => 'test',
            'APP_DEBUG' => '1',
            'TEST_SQLITE_PATH' => (string) $this->getEntityManager()->getConnection()->getParams()['path'],
            'XDEBUG_MODE' => 'off',
        ]);
        $process->mustRun();
        $this->assertSame('Settings and sum charts without legacy bootstrap passed.', $process->getOutput());

        $this->getEntityManager()->clear();
        $this->assertSame('imperial', $repository->findForAccountAndKey($account, 'DISTANCE_UNIT_SYSTEM')?->getValue());
        $this->assertSame('leer.png', $repository->findForAccountAndKey($account, 'DESIGN_BG_FILE')?->getValue());
        $this->assertSame('month', $repository->findForAccountAndKey($account, 'DB_DISPLAY_MODE')?->getValue());
        $this->assertSame('5', $repository->findForAccountAndKey($account, 'ELEVATION_TRESHOLD')?->getValue());
        $this->assertSame('31', $repository->findForAccountAndKey($account, 'VO2MAX_DAYS')?->getValue());
        $this->assertSame('5', $repository->findForAccountAndKey($account, 'ATL_DAYS')?->getValue());

        foreach (['VO2MAX_FORM', 'BASIC_ENDURANCE', 'MAX_CTL', 'MAX_ATL', 'MAX_TRIMP'] as $key) {
            $this->assertSame('0', $repository->findForAccountAndKey($account, $key)?->getValue());
        }

        $this->assertSame('metric', $repository->findForAccountAndKey($otherAccount, 'DISTANCE_UNIT_SYSTEM')?->getValue());
        $this->assertSame('77', $repository->findForAccountAndKey($otherAccount, 'VO2MAX_FORM')?->getValue());
        $this->assertSame('88', $repository->findForAccountAndKey($otherAccount, 'MAX_CTL')?->getValue());
    }

    public function testGeneralSettingsAcceptCompleteRenderedFormSubmission(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $page = $this->Client->xmlHttpRequest('GET', '/settings?key=config_tab_general');
        $this->assertStatusCode(200, $this->Client);

        $form = $page->filter('form#config_tab_general');
        $this->assertCount(1, $form);
        $this->assertCount(55, $form->filter('select, input:not([type="hidden"]):not([type="submit"])'));
        $this->assertCount(19, $form->filter('input[type="checkbox"]'));
        $this->assertCount(19, $form->filter('input[type="hidden"][name$="_sent"]'));
        $this->assertCount(0, $form->filter('[name="RUNNINGSPORT"]'));
        $this->assertCount(22, $form->filter('select'));
        $this->assertCount(1, $form->filter('div.w100.block input.middle-size[name="PLZ"]'));
        $this->assertCount(1, $form->filter('label[for="PLZ"] span[rel="tooltip"]'));
        $this->assertCount(1, $form->filter('.input-with-unit label.input-unit[for="VO2MAX_CORRECTION_POSITIVE_ELEVATION"]'));

        $values = $form->filter('input[type="submit"]')->form([
            'PLZ' => 'Berlin, de',
        ])->getPhpValues();
        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $values);

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#submit-info'));
        $this->assertCount(8, $page->filter('form#config_tab_general fieldset'));
        $this->assertSame('Berlin, de', $page->filter('input[name="PLZ"]')->attr('value'));

        $this->getEntityManager()->clear();
        $repository = self::getContainer()->get(ConfRepository::class);
        $this->assertSame('Berlin, de', $repository->findForAccountAndKey($this->Account, 'PLZ')?->getValue());
    }

    public function testGeneralSettingsUseRequestBodyAndPersistDistanceUnitChange(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');

        $token = $this->generalSettingsToken();
        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true&DISTANCE_UNIT_SYSTEM=metric', [
            '_token' => $token,
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#submit-info'));
        $this->assertCount(1, $page->filter('#submit-info a[href="settings?key=config_tab_sports"]'));
        $this->assertCount(1, $page->filter('template[data-runalyze-command="reload-content"]'));
        $this->assertSame('imperial', $page->filter('select[name="DISTANCE_UNIT_SYSTEM"] option[selected]')->attr('value'));

        $this->getEntityManager()->clear();
        $this->assertSame('imperial', self::getContainer()->get(ConfRepository::class)->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());

        $page = $this->Client->xmlHttpRequest('GET', '/settings?key=config_tab_general');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('imperial', $page->filter('select[name="DISTANCE_UNIT_SYSTEM"] option[selected]')->attr('value'));
        $this->assertCount(0, $page->filter('#submit-info'));
    }

    public function testGeneralSettingsRejectForeignSportIdsBeforeWritingAnyValue(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $account = $this->getEntityManager()->find(Account::class, $this->Account->getId());
        $this->assertInstanceOf(Account::class, $account);
        $this->Account = $account;

        $sports = $this->getEntityManager()->getRepository(Sport::class);
        $ownSport = $sports->findOneBy([
            'account' => $this->Account->getId(),
        ], [
            'id' => 'DESC',
        ]);
        $foreignSport = $sports->findOneBy([
            'account' => $otherAccount->getId(),
        ], [
            'id' => 'DESC',
        ]);
        $this->assertInstanceOf(Sport::class, $ownSport);
        $this->assertInstanceOf(Sport::class, $foreignSport);

        $repository = self::getContainer()->get(ConfRepository::class);
        $originalMainSport = $repository->findForAccountAndKey($this->Account, 'MAINSPORT')?->getValue();
        $originalRunningSport = $repository->findForAccountAndKey($this->Account, 'RUNNINGSPORT')?->getValue();
        $this->assertNotNull($originalMainSport);
        $this->assertNotNull($originalRunningSport);
        $repository->updateOrInsert($this->Account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');

        $this->loginClient($this->Client, $this->Account, 'default');

        $token = $this->generalSettingsToken();
        foreach (['MAINSPORT', 'RUNNINGSPORT'] as $key) {
            $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
                '_token' => $token,
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
                $key => (string) $foreignSport->getId(),
            ]);
            $this->assertStatusCode(400, $this->Client);

            $this->getEntityManager()->clear();
            $this->assertSame($originalMainSport, $repository->findForAccountAndKey($this->Account, 'MAINSPORT')?->getValue());
            $this->assertSame($originalRunningSport, $repository->findForAccountAndKey($this->Account, 'RUNNINGSPORT')?->getValue());
            $this->assertSame('metric', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());
        }

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'MAINSPORT' => (string) $ownSport->getId(),
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame((string) $ownSport->getId(), $page->filter('select[name="MAINSPORT"] option[selected]')->attr('value'));

        $this->getEntityManager()->clear();
        $this->assertSame((string) $ownSport->getId(), $repository->findForAccountAndKey($this->Account, 'MAINSPORT')?->getValue());
        $this->assertSame($originalRunningSport, $repository->findForAccountAndKey($this->Account, 'RUNNINGSPORT')?->getValue());
    }

    public function testSettingsRejectMalformedFormValuesBeforeWriting(): void
    {
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $this->loginClient($this->Client, $this->Account, 'default');

        $token = $this->generalSettingsToken();
        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
            'MAINSPORT' => ['1'],
        ]);
        $this->assertStatusCode(400, $this->Client);

        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
            'MAINSPORT_sent' => '1',
        ]);
        $this->assertStatusCode(400, $this->Client);

        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_plugins&form=true', [
            'plugin_modus_1' => ['1'],
        ]);
        $this->assertStatusCode(400, $this->Client);

        $this->getEntityManager()->clear();
        $this->assertSame('metric', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());
    }

    public function testGeneralSettingsRejectMissingInvalidAndPluginCsrfTokens(): void
    {
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $this->loginClient($this->Client, $this->Account, 'default');

        $token = $this->generalSettingsToken();
        $pluginPage = $this->Client->xmlHttpRequest('GET', '/settings?key=config_tab_plugins');
        $this->assertStatusCode(200, $this->Client);
        $pluginToken = (string) $pluginPage->filter('form#config_tab_plugins input[name="_token"]')->attr('value');

        foreach ([
            [],
            [
                '_token' => 'invalid',
            ],
            [
                '_token' => $pluginToken,
            ],
        ] as $invalidData) {
            $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $invalidData + [
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
            ]);
            $this->assertStatusCode(400, $this->Client);
        }

        $this->Client->xmlHttpRequest('POST', '/settings?form=true', [
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
        ]);
        $this->assertStatusCode(400, $this->Client);

        $this->getEntityManager()->clear();
        $this->assertSame('metric', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());

        $page = $this->Client->xmlHttpRequest('POST', '/settings?form=true', [
            '_token' => $token,
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#submit-info'));
        $this->getEntityManager()->clear();
        $this->assertSame('imperial', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());
    }

    public function testGeneralSettingsRejectInvalidChoicesBeforeWriting(): void
    {
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->generalSettingsToken();

        foreach (['WEEK_START', 'WEIGHT_UNIT', 'ENERGY_UNIT', 'TEMPERATURE_UNIT', 'HEART_RATE_UNIT'] as $key) {
            $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
                '_token' => $token,
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
                $key => 'invalid-choice',
            ]);
            $this->assertStatusCode(400, $this->Client);
        }

        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'DISTANCE_UNIT_SYSTEM' => 'invalid-choice',
        ]);
        $this->assertStatusCode(400, $this->Client);

        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
            'ENERGY_UNIT_sent' => '1',
        ]);
        $this->assertStatusCode(400, $this->Client);

        $this->getEntityManager()->clear();
        $this->assertSame('metric', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());
    }

    public function testActivityAndCalendarSettingsValidateChoicesBeforeWriting(): void
    {
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->generalSettingsToken();

        $choices = [
            'GMAP_PATH_PRECISION' => '10',
            'GMAP_PATH_BREAK' => '30',
            'TRAINING_PLOT_MODE' => 'pacepulse',
            'TRAINING_PLOT_PRECISION' => '500points',
            'PACE_Y_LIMIT_MIN' => '240',
            'PACE_Y_LIMIT_MAX' => '600',
            'PACE_Y_AXIS_TYPE' => 'LINEAR',
            'TRAINING_DECIMALS' => '2',
            'ELEVATION_METHOD' => 'none',
            'TRAINING_CREATE_MODE' => 'form',
            'TRAINING_SORT_SPORTS' => 'alpha',
            'TRAINING_SORT_TYPES' => 'id-desc',
            'TRAINING_SORT_SHOES' => 'alpha',
            'DB_DISPLAY_MODE' => 'month',
        ];

        foreach (array_keys($choices) as $key) {
            $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
                '_token' => $token,
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
                $key => 'invalid-choice',
            ]);
            $this->assertStatusCode(400, $this->Client);
        }

        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
            'TRAINING_DECIMALS_sent' => '1',
        ]);
        $this->assertStatusCode(400, $this->Client);

        $this->getEntityManager()->clear();
        $this->assertSame('metric', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
        ] + $choices);
        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()->clear();
        foreach ($choices as $key => $value) {
            $this->assertSame($value, $page->filter('select[name="' . $key . '"] option[selected]')->attr('value'));
            $this->assertSame($value, $repository->findForAccountAndKey($this->Account, $key)?->getValue());
        }
        $this->assertSame('metric', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());
    }

    public function testGeneralSettingsRejectInvalidNumbersBeforeWriting(): void
    {
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->generalSettingsToken();

        $invalidValues = [
            'ELEVATION_TRESHOLD' => '-1',
            'VO2MAX_DAYS' => '0',
            'VO2MAX_CORRECTION_POSITIVE_ELEVATION' => '2.5',
            'VO2MAX_CORRECTION_NEGATIVE_ELEVATION' => '-1m',
            'ATL_DAYS' => '0',
            'CTL_DAYS' => '-42',
            'BE_MIN_KM_FOR_LONGJOG' => '-1',
            'BE_DAYS_FOR_LONGJOGS' => '0',
            'BE_DAYS_FOR_WEEK_KM' => '0',
            'BE_DAYS_FOR_WEEK_KM_MIN' => '0',
            'VO2MAX_MANUAL_CORRECTOR' => '2,01',
            'VO2MAX_MANUAL_VALUE' => '55garbage',
            'BE_PERCENTAGE_WEEK_KM' => '1,01',
        ];

        foreach ($invalidValues as $key => $value) {
            $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
                '_token' => $token,
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
                $key => $value,
            ]);
            $this->assertStatusCode(400, $this->Client);
        }

        foreach (['ATL_DAYS', 'BE_PERCENTAGE_WEEK_KM'] as $key) {
            $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
                '_token' => $token,
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
                $key . '_sent' => '1',
            ]);
            $this->assertStatusCode(400, $this->Client);
        }

        $this->getEntityManager()->clear();
        $this->assertSame('metric', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());
    }

    public function testGeneralSettingsAcceptSignedIntegersCommaDecimalsAndOptionalValues(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->generalSettingsToken();

        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'ELEVATION_TRESHOLD' => '0',
            'VO2MAX_CORRECTION_NEGATIVE_ELEVATION' => '-2',
            'VO2MAX_MANUAL_CORRECTOR' => '0,9',
            'VO2MAX_MANUAL_VALUE' => '55,5',
            'BE_PERCENTAGE_WEEK_KM' => '0,68',
        ]);
        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()->clear();
        $repository = self::getContainer()->get(ConfRepository::class);
        $this->assertSame('0', $repository->findForAccountAndKey($this->Account, 'ELEVATION_TRESHOLD')?->getValue());
        $this->assertSame('-2', $repository->findForAccountAndKey($this->Account, 'VO2MAX_CORRECTION_NEGATIVE_ELEVATION')?->getValue());
        $this->assertSame('0.9', $repository->findForAccountAndKey($this->Account, 'VO2MAX_MANUAL_CORRECTOR')?->getValue());
        $this->assertSame('55,5', $repository->findForAccountAndKey($this->Account, 'VO2MAX_MANUAL_VALUE')?->getValue());
        $this->assertSame('0.68', $repository->findForAccountAndKey($this->Account, 'BE_PERCENTAGE_WEEK_KM')?->getValue());

        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'VO2MAX_MANUAL_VALUE' => '',
            'VO2MAX_MANUAL_CORRECTOR' => '',
        ]);
        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()->clear();
        $this->assertSame('', $repository->findForAccountAndKey($this->Account, 'VO2MAX_MANUAL_VALUE')?->getValue());
        $this->assertSame('', $repository->findForAccountAndKey($this->Account, 'VO2MAX_MANUAL_CORRECTOR')?->getValue());
    }

    public function testGeneralSettingsRecalculateShapesOncePerSubmissionForTheAuthenticatedAccount(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $account = $this->getEntityManager()->find(Account::class, $this->Account->getId());
        $this->assertInstanceOf(Account::class, $account);
        $this->Account = $account;

        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'data', 'VO2MAX_FORM', '42');
        $repository->updateOrInsert($this->Account, 'data', 'BASIC_ENDURANCE', '85');
        $repository->updateOrInsert($otherAccount, 'data', 'VO2MAX_FORM', '77');
        $repository->updateOrInsert($otherAccount, 'data', 'BASIC_ENDURANCE', '88');

        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->generalSettingsToken();

        $settings = [
            '_token' => $token,
            'VO2MAX_DAYS' => '31',
            'VO2MAX_MANUAL_CORRECTOR' => '0.9',
            'BE_DAYS_FOR_LONGJOGS' => '71',
            'BE_PERCENTAGE_WEEK_KM' => '0.68',
        ];
        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(2, $page->filter('#submit-info .info'));
        $this->assertStringContainsString('42.0', $page->filter('#submit-info .info')->eq(0)->text());
        $this->assertStringContainsString('85', $page->filter('#submit-info .info')->eq(1)->text());
        $this->assertSame('2', $page->filter('#submit-info .info sub')->text());
        $this->assertSame('0.0', $page->filter('#submit-info .info')->eq(0)->filter('strong')->text());
        $this->assertSame('0 %', $page->filter('#submit-info .info')->eq(1)->filter('strong')->text());

        $this->getEntityManager()->clear();
        $repository = self::getContainer()->get(ConfRepository::class);
        $this->assertSame('0', $repository->findForAccountAndKey($this->Account, 'VO2MAX_FORM')?->getValue());
        $this->assertSame('0', $repository->findForAccountAndKey($this->Account, 'BASIC_ENDURANCE')?->getValue());
        $this->assertSame('77', $repository->findForAccountAndKey($otherAccount, 'VO2MAX_FORM')?->getValue());
        $this->assertSame('88', $repository->findForAccountAndKey($otherAccount, 'BASIC_ENDURANCE')?->getValue());

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $page->filter('#submit-info .info'));

        $settings['VO2MAX_DAYS'] = '32';
        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(2, $page->filter('#submit-info .info'));

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'VO2MAX_MANUAL_VALUE' => '45,5',
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#submit-info .info'));
        $this->assertStringContainsString('Marathon shape', $page->filter('#submit-info .info')->text());
    }

    public function testGeneralSettingsRecalculateTrimpMaximaOncePerChangedSubmission(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $account = $this->getEntityManager()->find(Account::class, $this->Account->getId());
        $this->assertInstanceOf(Account::class, $account);
        $this->Account = $account;

        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'data', 'MAX_CTL', '45');
        $repository->updateOrInsert($this->Account, 'data', 'MAX_ATL', '67');
        $repository->updateOrInsert($this->Account, 'data', 'MAX_TRIMP', '123');
        $repository->updateOrInsert($otherAccount, 'data', 'MAX_CTL', '77');
        $repository->updateOrInsert($otherAccount, 'data', 'MAX_ATL', '88');
        $repository->updateOrInsert($otherAccount, 'data', 'MAX_TRIMP', '99');

        $this->loginClient($this->Client, $this->Account, 'default');
        $settings = [
            '_token' => $this->generalSettingsToken(),
            'ATL_DAYS' => '5',
            'CTL_DAYS' => '9',
        ];

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(2, $page->filter('#submit-info .info'));
        $this->assertStringContainsString('45', $page->filter('#submit-info .info')->eq(0)->text());
        $this->assertStringContainsString('67', $page->filter('#submit-info .info')->eq(1)->text());
        $this->assertSame('1', $page->filter('#submit-info .info')->eq(0)->filter('strong')->text());
        $this->assertSame('1', $page->filter('#submit-info .info')->eq(1)->filter('strong')->text());

        $this->getEntityManager()->clear();
        $repository = self::getContainer()->get(ConfRepository::class);
        $this->assertSame('0', $repository->findForAccountAndKey($this->Account, 'MAX_CTL')?->getValue());
        $this->assertSame('0', $repository->findForAccountAndKey($this->Account, 'MAX_ATL')?->getValue());
        $this->assertSame('0', $repository->findForAccountAndKey($this->Account, 'MAX_TRIMP')?->getValue());
        $this->assertSame('77', $repository->findForAccountAndKey($otherAccount, 'MAX_CTL')?->getValue());
        $this->assertSame('88', $repository->findForAccountAndKey($otherAccount, 'MAX_ATL')?->getValue());
        $this->assertSame('99', $repository->findForAccountAndKey($otherAccount, 'MAX_TRIMP')?->getValue());

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $page->filter('#submit-info .info'));

        $settings['ATL_DAYS'] = '6';
        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(2, $page->filter('#submit-info .info'));
    }

    public function testGeneralSettingsRejectInternalAndInvalidFieldsBeforeWriting(): void
    {
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'general', 'DISTANCE_UNIT_SYSTEM', 'metric');
        $repository->updateOrInsert($this->Account, 'activity-form', 'FORMULAR_SHOW_SPORT', 'true');
        $repository->updateOrInsert($this->Account, 'activity-view', 'TRAINING_LEAFLET_LAYER', 'OpenStreetMap');
        $repository->updateOrInsert($this->Account, 'activity-form', 'GARMIN_IGNORE_IDS', '2013-02-28T08:29:54Z');
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->generalSettingsToken();

        $invalidValues = [
            'FORMULAR_SHOW_SPORT_sent' => 'true',
            'TRAINING_LEAFLET_LAYER' => 'other',
            'GARMIN_IGNORE_IDS' => 'other',
            'UNKNOWN_SETTING' => '1',
            'DESIGN_BG_FILE' => 'nonexistent.jpg',
            'DESIGN_BG_FILE_sent' => 'true',
            'TRAINING_MAP_SHOW_FIRST' => 'false',
            'PLZ' => str_repeat('x', 256),
        ];

        foreach ($invalidValues as $key => $value) {
            $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
                '_token' => $token,
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
                $key => $value,
            ]);
            $this->assertStatusCode(400, $this->Client);
        }

        $this->getEntityManager()->clear();
        $this->assertSame('metric', $repository->findForAccountAndKey($this->Account, 'DISTANCE_UNIT_SYSTEM')?->getValue());
        $this->assertSame('true', $repository->findForAccountAndKey($this->Account, 'FORMULAR_SHOW_SPORT')?->getValue());
        $this->assertSame('OpenStreetMap', $repository->findForAccountAndKey($this->Account, 'TRAINING_LEAFLET_LAYER')?->getValue());
        $this->assertSame('2013-02-28T08:29:54Z', $repository->findForAccountAndKey($this->Account, 'GARMIN_IGNORE_IDS')?->getValue());
    }

    public function testPresentationCommandsUseChangedAccountSettings(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $account = $this->getEntityManager()->find(Account::class, $this->Account->getId());
        $this->assertInstanceOf(Account::class, $account);
        $this->Account = $account;

        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'design', 'DESIGN_BG_FILE', 'runalyze.jpg');
        $repository->updateOrInsert($this->Account, 'data-browser', 'DB_DISPLAY_MODE', 'week');
        $repository->updateOrInsert($this->Account, 'activity-view', 'ELEVATION_TRESHOLD', '3');
        $repository->updateOrInsert($otherAccount, 'design', 'DESIGN_BG_FILE', 'runalyze.jpg');
        $repository->updateOrInsert($otherAccount, 'data-browser', 'DB_DISPLAY_MODE', 'week');

        $this->loginClient($this->Client, $this->Account, 'default');
        $settings = [
            '_token' => $this->generalSettingsToken(),
            'DESIGN_BG_FILE' => 'leer.png',
            'DB_DISPLAY_MODE' => 'month',
            'ELEVATION_TRESHOLD' => '5',
        ];

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('template[data-runalyze-command="set-background-image"][data-runalyze-background="assets/v2.x/img/backgrounds/leer.png"]'));
        $this->assertCount(1, $page->filter('template[data-runalyze-command="change-data-browser-range"][data-runalyze-range="month"]'));
        $this->assertStringContainsString('Database cleanup', $page->filter('#submit-info')->text());
        $this->assertSame('Database cleanup', $page->filter('#submit-info .warning em')->text());

        $this->getEntityManager()->clear();
        $repository = self::getContainer()->get(ConfRepository::class);
        $this->assertSame('leer.png', $repository->findForAccountAndKey($this->Account, 'DESIGN_BG_FILE')?->getValue());
        $this->assertSame('month', $repository->findForAccountAndKey($this->Account, 'DB_DISPLAY_MODE')?->getValue());
        $this->assertSame('runalyze.jpg', $repository->findForAccountAndKey($otherAccount, 'DESIGN_BG_FILE')?->getValue());
        $this->assertSame('week', $repository->findForAccountAndKey($otherAccount, 'DB_DISPLAY_MODE')?->getValue());

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $page->filter('template[data-runalyze-command="set-background-image"]'));
        $this->assertCount(0, $page->filter('template[data-runalyze-command="change-data-browser-range"]'));
        $this->assertStringNotContainsString('Database cleanup', $page->filter('#submit-info')->text());
        $this->assertCount(0, $page->filter('#submit-info .warning'));

        $settings['DB_DISPLAY_MODE'] = 'week';
        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', $settings);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('template[data-runalyze-command="change-data-browser-range"][data-runalyze-range="week"]'));
        $this->assertCount(0, $page->filter('template[data-runalyze-command="set-background-image"]'));
    }

    public function testGeneralSettingsPreserveCheckboxPresenceAndBackgroundSelection(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'activity-view', 'TRAINING_MAP_SHOW_FIRST', 'false');
        $repository->updateOrInsert($this->Account, 'activity-view', 'TRAINING_MAP_ZOOM_ON_SCROLL', 'true');
        $repository->updateOrInsert($this->Account, 'design', 'DESIGN_BG_FILE', 'runalyze.jpg');

        $token = $this->generalSettingsToken();

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'TRAINING_MAP_SHOW_FIRST' => 'on',
            'TRAINING_MAP_SHOW_FIRST_sent' => 'true',
            'DESIGN_BG_FILE' => 'leer.png',
            'PLZ' => 'Berlin, de',
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('leer.png', $page->filter('select[name="DESIGN_BG_FILE"] option[selected]')->attr('value'));
        $this->assertCount(1, $page->filter('template[data-runalyze-command="set-background-image"][data-runalyze-background="assets/v2.x/img/backgrounds/leer.png"]'));

        $this->getEntityManager()->clear();
        $this->assertSame('true', $repository->findForAccountAndKey($this->Account, 'TRAINING_MAP_SHOW_FIRST')?->getValue());
        $this->assertSame('true', $repository->findForAccountAndKey($this->Account, 'TRAINING_MAP_ZOOM_ON_SCROLL')?->getValue());
        $this->assertSame('leer.png', $repository->findForAccountAndKey($this->Account, 'DESIGN_BG_FILE')?->getValue());
        $this->assertSame('Berlin, de', $repository->findForAccountAndKey($this->Account, 'PLZ')?->getValue());

        $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_general&form=true', [
            '_token' => $token,
            'TRAINING_MAP_SHOW_FIRST_sent' => 'true',
            'PLZ' => '',
        ]);
        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()->clear();
        $this->assertSame('false', $repository->findForAccountAndKey($this->Account, 'TRAINING_MAP_SHOW_FIRST')?->getValue());
        $this->assertSame('true', $repository->findForAccountAndKey($this->Account, 'TRAINING_MAP_ZOOM_ON_SCROLL')?->getValue());
        $this->assertSame('leer.png', $repository->findForAccountAndKey($this->Account, 'DESIGN_BG_FILE')?->getValue());
        $this->assertSame('', $repository->findForAccountAndKey($this->Account, 'PLZ')?->getValue());
    }

    private function generalSettingsToken(): string
    {
        $page = $this->Client->xmlHttpRequest('GET', '/settings?key=config_tab_general');
        $this->assertStatusCode(200, $this->Client);
        $token = (string) $page->filter('form#config_tab_general input[name="_token"]')->attr('value');
        $this->assertNotSame('', $token);

        return $token;
    }

    public function testMainSportOptionsAreScopedToTheAuthenticatedAccount(): void
    {
        $otherAccount = $this->registerUniqueAccount();

        foreach ([$this->Account, $otherAccount, $this->Account] as $index => $account) {
            $sports = $this->getEntityManager()->getRepository(Sport::class)->findBy([
                'account' => $account->getId(),
            ], [
                'id' => 'ASC',
            ]);
            $expected = array_map(static fn (Sport $sport): string => (string) $sport->getId(), $sports);
            $this->assertNotEmpty($expected);

            $this->loginClient($this->Client, $account, 'default');
            $page = $this->Client->xmlHttpRequest('GET', '/settings?key=config_tab_general');

            $this->assertStatusCode(200, $this->Client);
            $this->assertSame($expected, $page->filter('select[name="MAINSPORT"] option')->each(
                static fn (Crawler $option): ?string => $option->attr('value')
            ));

            if ($index === 0) {
                $entityManager = $this->getEntityManager();
                $owner = $entityManager->find(Account::class, $account->getId());
                $this->assertInstanceOf(Account::class, $owner);

                $sport = new Sport()
                    ->setAccount($owner)
                    ->setName('New account sport');
                $entityManager->persist($sport);
                $entityManager->flush();
            }
        }
    }

    public function testPluginSettingsPreserveFlatFormFieldsAndPersistChanges(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $page = $this->Client->xmlHttpRequest('GET', '/settings?key=config_tab_plugins');

        $this->assertStatusCode(200, $this->Client);
        $form = $page->filter('form#config_tab_plugins');
        $this->assertCount(1, $form);
        $this->assertSame('settings?key=config_tab_plugins&form=true', $form->attr('action'));
        $this->assertCount(1, $form->filter('input[name="configTabKey"][value="config_tab_plugins"]'));
        $this->assertCount(3, $form->filter('legend[data-runalyze-fieldset-exclusive]'));
        $this->assertCount(1, $form->filter('input[name="submit"][type="submit"]'));
        $this->assertCount(2, $form->filter('fieldset.collapsed'));
        $this->assertCount(2, $form->filter('legend button[aria-expanded="false"]'));
        $this->assertCount(1, $form->filter('legend button[aria-expanded="true"]'));
        $this->assertSame(['_legend_0', '_legend_1', '_legend_2'], $form->filter('fieldset')->each(
            static fn (Crawler $fieldset): ?string => $fieldset->attr('id')
        ));

        $select = $form->filter('select[name^="plugin_modus_"]')->first();
        $this->assertCount(1, $select);
        $id = (int) substr((string) $select->attr('name'), strlen('plugin_modus_'));
        $this->assertGreaterThan(0, $id);
        $row = $form->filter('[id="' . $id . '_tr"]');
        $this->assertCount(1, $row->filter('input[name="plugin_order_' . $id . '"].plugin-position[data-runalyze-row-position]'));
        $this->assertCount(1, $row->filter('[data-runalyze-row-move="up"]'));
        $this->assertCount(1, $row->filter('[data-runalyze-row-move="down"]'));
        $this->assertSame(['1', '2', '0'], $select->filter('option')->each(
            static fn (Crawler $option): ?string => $option->attr('value')
        ));

        $token = (string) $form->filter('input[name="_token"]')->attr('value');
        $this->assertNotSame('', $token);
        $plugin = $this->getEntityManager()->getRepository(Plugin::class)->find($id);
        $this->assertInstanceOf(Plugin::class, $plugin);
        $active = $plugin->getActive() === Plugin::STATE_ACTIVE ? Plugin::STATE_HIDDEN : Plugin::STATE_ACTIVE;
        $order = $plugin->getOrder() + 1;

        foreach ([
            [
                'plugin_modus_' . $id => (string) $active,
                'plugin_order_' . $id => (string) $order,
            ],
            [
                '_token' => 'invalid',
                'plugin_modus_' . $id => (string) $active,
                'plugin_order_' . $id => (string) $order,
            ],
            [
                '_token' => $token,
                'plugin_modus_' . $id => '1.5',
                'plugin_order_' . $id => (string) $order,
            ],
            [
                '_token' => $token,
                'plugin_modus_' . $id => (string) $active,
                'plugin_order_' . $id => '256',
            ],
            [
                '_token' => $token,
                'plugin_modus_' . $id => (string) $active,
            ],
            [
                '_token' => $token,
                'plugin_modus_0' => '1',
                'plugin_order_0' => '1',
            ],
        ] as $invalidData) {
            $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_plugins&form=true', $invalidData);
            $this->assertStatusCode(400, $this->Client);
        }

        $this->getEntityManager()->clear();
        $unchanged = $this->getEntityManager()->getRepository(Plugin::class)->find($id);
        $this->assertInstanceOf(Plugin::class, $unchanged);
        $this->assertSame($plugin->getActive(), $unchanged->getActive());
        $this->assertSame($plugin->getOrder(), $unchanged->getOrder());

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_plugins&form=true', [
            '_token' => $token,
            'plugin_modus_' . $id => (string) $active,
            'plugin_order_' . $id => (string) $order,
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#submit-info'));
        $this->assertCount(1, $page->filter('template[data-runalyze-command="reload-content"]'));
        $this->assertSame((string) $active, $page->filter('select[name="plugin_modus_' . $id . '"] option[selected]')->attr('value'));

        $this->getEntityManager()->clear();
        $saved = $this->getEntityManager()->getRepository(Plugin::class)->find($id);
        $this->assertInstanceOf(Plugin::class, $saved);
        $this->assertSame($active, $saved->getActive());
        $this->assertSame($order, $saved->getOrder());

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_plugins&form=true', [
            '_token' => $token,
            'plugin_modus_' . $id => (string) $active,
            'plugin_order_' . $id => (string) $order,
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#submit-info'));
        $this->assertCount(0, $page->filter('template[data-runalyze-command="reload-content"]'));

        $page = $this->Client->xmlHttpRequest('POST', '/settings?key=config_tab_plugins&form=true', [
            '_token' => $token,
            'plugin_modus_' . $id => '0',
            'plugin_order_' . $id => '255',
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('template[data-runalyze-command="reload-content"]'));
        $this->getEntityManager()->clear();
        $saved = $this->getEntityManager()->getRepository(Plugin::class)->find($id);
        $this->assertInstanceOf(Plugin::class, $saved);
        $this->assertSame(Plugin::STATE_INACTIVE, $saved->getActive());
        $this->assertSame(255, $saved->getOrder());
    }

    public function testLegacyPluginTabPreservesRenderingAndExplicitSettingsUpdates(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->xmlHttpRequest('GET', '/settings?key=config_tab_general');
        $this->assertStatusCode(200, $this->Client);

        $container = self::getContainer();
        $tab = new ConfigTabPlugins(
            $container->get(PluginInstallationManager::class),
            $container->get(PluginSettingsProvider::class),
            $container->get(Environment::class),
            'legacy-token'
        );

        $this->assertSame('settings?key=config_tab_plugins&external=true', ConfigTabPlugins::getExternalUrl());
        $renderer = new LegacyPluginOutputRenderer();
        $page = new Crawler((string) $renderer->render($tab->display(...))->getContent());
        $form = $page->filter('form#config_tab_plugins');
        $this->assertCount(1, $form);
        $this->assertSame('settings?key=config_tab_plugins&form=true', $form->attr('action'));
        $this->assertCount(1, $form->filter('input[name="_token"][value="legacy-token"]'));
        $this->assertCount(3, $form->filter('legend[data-runalyze-fieldset-exclusive]'));
        $this->assertCount(2, $form->filter('fieldset.collapsed'));

        $select = $form->filter('select[name^="plugin_modus_"]')->first();
        $this->assertCount(1, $select);
        $id = (int) substr((string) $select->attr('name'), strlen('plugin_modus_'));
        $plugin = $this->getEntityManager()->getRepository(Plugin::class)->find($id);
        $this->assertInstanceOf(Plugin::class, $plugin);
        $active = $plugin->getActive() === Plugin::STATE_ACTIVE ? Plugin::STATE_HIDDEN : Plugin::STATE_ACTIVE;
        $order = $plugin->getOrder() + 1;

        $this->assertSame(ReloadFlag::NONE, $tab->parsePostData([]));
        $this->assertSame(ReloadFlag::NONE, $tab->parsePostData([
            'plugin_modus_' . $id => (string) $active,
        ]));
        $this->getEntityManager()->clear();
        $unchanged = $this->getEntityManager()->getRepository(Plugin::class)->find($id);
        $this->assertInstanceOf(Plugin::class, $unchanged);
        $this->assertSame($plugin->getActive(), $unchanged->getActive());
        $this->assertSame($plugin->getOrder(), $unchanged->getOrder());

        $settings = [
            'plugin_modus_' . $id => (string) $active,
            'plugin_order_' . $id => (string) $order,
        ];
        $this->assertSame(ReloadFlag::ALL, $tab->parsePostData($settings));
        $this->assertSame(ReloadFlag::NONE, $tab->parsePostData($settings));

        $this->getEntityManager()->clear();
        $saved = $this->getEntityManager()->getRepository(Plugin::class)->find($id);
        $this->assertInstanceOf(Plugin::class, $saved);
        $this->assertSame($active, $saved->getActive());
        $this->assertSame($order, $saved->getOrder());
    }

    public function testPluginSettingsCanBeOpenedAsFullPage(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $page = $this->Client->request('GET', '/settings?key=config_tab_plugins&external=true');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#headline'));
        $this->assertCount(1, $page->filter('#config-tabs form#config_tab_plugins'));
        $this->assertCount(1, $page->filter('form#config_tab_plugins input[name="_token"]'));
        $this->assertCount(0, $page->filter('#submit-info'));
    }

    #[DataProvider('settingsTabRequests')]
    public function testWindowConfigActionSelectsAndSubmitsTabs(
        string $method,
        string $query,
        bool $showContainer,
        bool $showPlugins,
        bool $showSaved
    ): void {
        $this->loginClient($this->Client, $this->Account, 'default');
        $parameters = [];
        if ($method === 'POST' && $showPlugins) {
            $tokenPage = $this->Client->xmlHttpRequest('GET', '/settings?key=config_tab_plugins');
            $parameters['_token'] = (string) $tokenPage->filter('input[name="_token"]')->attr('value');
        }
        $page = $this->Client->xmlHttpRequest($method, '/settings?' . $query, $parameters);

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount((int) $showContainer, $page->filter('#config-tabs'));
        $this->assertCount((int) $showPlugins, $page->filter('#config_tab_plugins'));
        $this->assertCount((int) $showSaved, $page->filter('#submit-info'));
        $this->assertCount(1, $page->filter('template[data-runalyze-command="reset-overlay-classes"]'));
        $this->assertStringNotContainsString('Runalyze.Overlay.removeClasses();', (string) $this->Client->getResponse()->getContent());
    }

    /**
     * @return iterable<string, array{string, string, bool, bool, bool}>
     */
    public static function settingsTabRequests(): iterable
    {
        yield 'tab fragment' => ['GET', 'key=config_tab_plugins', false, true, false];
        yield 'external tab' => ['GET', 'key=config_tab_plugins&external=true', true, true, false];
        yield 'form URL in a GET' => ['GET', 'key=config_tab_plugins&form=true', true, true, false];
        yield 'submitted tab' => ['POST', 'key=config_tab_plugins&form=true', true, true, true];
        yield 'unknown submitted tab' => ['POST', 'key=unknown&form=true', true, false, false];
    }

    #[DataProvider('retiredConfigurationRequests')]
    public function testRetiredConfigurationRouteDoesNotModifyPreferences(string $key, string $value): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $repository = self::getContainer()->get(ConfRepository::class);
        $repository->updateOrInsert($this->Account, 'activity-form', 'GARMIN_IGNORE_IDS', '2013-02-28T08:29:54Z');
        $repository->updateOrInsert($this->Account, 'activity-form', 'FORMULAR_SHOW_SPORT', 'true');
        $repository->updateOrInsert($this->Account, 'activity-view', 'TRAINING_LEAFLET_LAYER', 'OpenStreetMap');

        $this->Client->request('GET', '/call/ajax.change.Config.php?' . http_build_query([
            'key' => $key,
            'value' => $value,
        ]));

        $this->assertStatusCode(404, $this->Client);
        $this->getEntityManager()->clear();
        $this->assertSame('2013-02-28T08:29:54Z', $repository->findForAccountAndKey($this->Account, 'GARMIN_IGNORE_IDS')?->getValue());
        $this->assertSame('true', $repository->findForAccountAndKey($this->Account, 'FORMULAR_SHOW_SPORT')?->getValue());
        $this->assertSame('OpenStreetMap', $repository->findForAccountAndKey($this->Account, 'TRAINING_LEAFLET_LAYER')?->getValue());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function retiredConfigurationRequests(): iterable
    {
        yield 'ignored activity' => ['garmin-ignore', '2020-06-15T10:00:00Z'];
        yield 'fieldset visibility' => ['show-SPORT', 'false'];
        yield 'map layer' => ['leaflet-layer', 'OpenStreetMap (de)'];
    }

    public function testRetiredActivityMatcherRouteReturnsNotFound(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        foreach (['GET', 'POST'] as $method) {
            $this->Client->request($method, '/_internal/activity/matcher');

            $this->assertStatusCode(404, $this->Client);
        }
    }

    public function testWindowSearchActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/my/search');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testWindowSearchActionRendersTheSearchFormForAuthenticatedUser(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/my/search');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(
            'Search for activities',
            (string) $this->Client->getResponse()
                ->getContent()
        );
    }

    public function testWindowsPlotSumDataActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/call/window.plotSumData.php');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testWindowsPlotSumDataActionRendersForAuthenticatedUserWithoutLeakingASessionException(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->request('GET', '/call/window.plotSumData.php');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Monthly chart:', $page->filter('.panel-heading h1')->text());
        $this->assertGreaterThan(0, $page->filter('.panel-menu li.active a[href^="/call/window.plotSumData.php?type=month&y=last12months"]')->count());
        $this->assertStringNotContainsString(
            'Failed to start the session',
            (string) $this->Client->getResponse()
                ->getContent()
        );
    }

    public function testLoginActionRendersWithoutRequiringAuthentication(): void
    {
        $page = $this->Client->request('GET', '/call/login.php');

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('/en/login', $this->Client->getResponse()->headers->get('X-Runalyze-Login-Url'));
        $this->assertCount(1, $page->filter('p.error a[href="/en/login"]'));
        $this->assertCount(0, $page->filter('script'));
        $this->assertTrue($this->Client->getResponse()->headers->hasCacheControlDirective('no-store'));
    }

    public function testLegacyAjaxLoginActionPreservesBasePath(): void
    {
        $page = $this->Client->request('POST', '/runalyze/call/login.php', server: [
            'SCRIPT_NAME' => '/runalyze/index.php',
            'SCRIPT_FILENAME' => '/var/www/public/index.php',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('/runalyze/en/login', $this->Client->getResponse()->headers->get('X-Runalyze-Login-Url'));
        $this->assertCount(1, $page->filter('p.error a[href="/runalyze/en/login"]'));
    }
}
