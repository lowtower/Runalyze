<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Component\Account\UserRole;
use App\Console\ConsoleCommandRunner;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\CommandLoader\FactoryCommandLoader;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Lock\LockFactory;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class UpdateControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (self::getContainer()->getParameter('app.update_disabled') !== 'no') {
            self::markTestSkipped('The /update routes are disabled (app.update_disabled != "no") in this environment.');
        }
    }

    public function testGuestCannotAccessUpdates(): void
    {
        $this->Client->request('GET', '/update');
        $this->assertStatusCode(302, $this->Client);
        $this->assertStringEndsWith('/login', (string) $this->Client->getResponse()->headers->get('Location'));

        $this->Client->request('POST', '/update/start');
        $this->assertStatusCode(302, $this->Client);
        $this->assertStringEndsWith('/login', (string) $this->Client->getResponse()->headers->get('Location'));
    }

    public function testRegularUserCannotAccessUpdates(): void
    {
        $this->loginClient($this->Client, $this->getDefaultAccount(), 'default');

        $this->Client->request('GET', '/update');
        $this->assertStatusCode(403, $this->Client);

        $this->Client->request('POST', '/update/start');
        $this->assertStatusCode(403, $this->Client);
    }

    public function testAdministratorCanViewUpdateStatus(): void
    {
        $this->loginAsAdmin();
        $page = $this->Client->request('GET', '/update');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('a[href="/admin/system"]'));
        $this->assertCount(1, $page->filter('link[rel="stylesheet"][href^="/build/ui-"][href$=".css"]'));
        $this->assertCount(0, $page->filter('link[href*="runalyze-installer.css"]'));
        $this->assertCount(1, $page->filter('body.ui main h1'));
        $this->assertCount(0, $page->filter('meta[name="viewport"][content*="user-scalable=no"]'));
        $this->assertCount(0, $page->filter('script'));
    }

    public function testUpdateActionUsesUiStylesheetBelowWebRoot(): void
    {
        $this->loginAsAdmin();
        $page = $this->Client->request('GET', '/runalyze/update', server: [
            'SCRIPT_NAME' => '/runalyze/index.php',
            'SCRIPT_FILENAME' => '/var/www/public/index.php',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('link[rel="stylesheet"][href^="/runalyze/build/ui-"][href$=".css"]'));
        $this->assertCount(0, $page->filter('link[href*="runalyze-installer.css"]'));
        $this->assertCount(1, $page->filter('body.ui main h1'));
        $this->assertCount(0, $page->filter('meta[name="viewport"][content*="user-scalable=no"]'));
        $this->assertCount(0, $page->filter('script'));
    }

    public function testUpdateActionRendersRealMigrationCommandOutput(): void
    {
        $this->loginAsAdmin();
        $this->Client->request('GET', '/update');

        $this->assertStatusCode(200, $this->Client);

        $content = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('Migration Namespaces', $content);
        $this->assertStringContainsString('Available', $content);
        $this->assertStringContainsString(self::getContainer()->getParameter('app.database_prefix') . 'migration_versions', $content);
        $this->assertStringNotContainsString('metadata storage is not up to date', $content);
    }

    #[WithEnvironmentVariable('SHELL_VERBOSITY', '-1')]
    public function testUpdateActionSucceedsEvenWhenShellVerbosityWasLeftQuietByAnEarlierCommand(): void
    {
        $this->loginAsAdmin();
        $this->Client->request('GET', '/update');

        $this->assertStatusCode(200, $this->Client);
        $content = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('Migration Namespaces', $content);
        $this->assertStringContainsString('Available', $content);
        $this->assertStringNotContainsString('metadata storage is not up to date', $content);
        $this->assertSame('-1', $_ENV['SHELL_VERBOSITY']);
    }

    public function testAdministratorNeedsAValidCsrfTokenToStartAnUpdate(): void
    {
        $this->loginAsAdmin();

        $this->Client->request('GET', '/update/start');
        $this->assertStatusCode(405, $this->Client);

        $this->Client->request('POST', '/update/start', [
            '_token' => 'invalid',
        ]);
        $this->assertStatusCode(403, $this->Client);
    }

    #[DataProvider('migrationResults')]
    public function testAdministratorSeesTheResultOfTheUpdate(string $output, int $exitCode, bool $upToDate, bool $executed): void
    {
        $page = $this->startUpdate($output, $exitCode);

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame($upToDate, str_contains($page->text(), 'No update needed'));
        $this->assertSame($executed, str_contains($page->text(), 'Migrations have been executed'));
        $dump = $page->filter('pre')->text();
        $this->assertStringContainsString($output, $dump);
        $this->assertSame($exitCode === Command::SUCCESS, str_contains($dump, 'Messenger setup'));
    }

    /**
     * @return iterable<string, array{string, int, bool, bool}>
     */
    public static function migrationResults(): iterable
    {
        yield 'executed' => ['Successfully migrated to version: App\Migrations\Version1', Command::SUCCESS, false, true];
        yield 'up to date' => ['Already at the latest version ("App\Migrations\Version1")', Command::SUCCESS, true, false];
        yield 'failed' => ['Migration App\Migrations\Version1 failed', Command::FAILURE, false, false];
    }

    public function testFailedMessengerSetupDoesNotReportAnUpToDateInstallation(): void
    {
        $page = $this->startUpdate('Already at the latest version', Command::SUCCESS, Command::FAILURE);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString('No update needed', $page->text());
        $this->assertStringNotContainsString('Migrations have been executed', $page->text());
        $this->assertStringContainsString('Messenger setup', $page->filter('pre')->text());
    }

    public function testUpdateIsRejectedWhileAnotherOneIsRunning(): void
    {
        $lock = self::getContainer()->get(LockFactory::class)->createLock('runalyze-database-update');
        $this->assertTrue($lock->acquire());

        try {
            $page = $this->startUpdate('must not run', Command::SUCCESS);

            $this->assertStatusCode(409, $this->Client);
            $this->assertStringContainsString('A database update is already running.', $page->text());
            $this->assertStringNotContainsString('must not run', $page->text());
        } finally {
            $lock->release();
        }
    }

    private function startUpdate(string $output, int $exitCode, int $messengerExitCode = Command::SUCCESS): Crawler
    {
        $this->Client->disableReboot();
        self::getContainer()->set(ConsoleCommandRunner::class, new ConsoleCommandRunner($this->createKernelWithCommands([
            'doctrine:migrations:status' => static fn (): int => Command::SUCCESS,
            'doctrine:migrations:migrate' => static function (OutputInterface $console) use ($output, $exitCode): int {
                $console->writeln($output, OutputInterface::OUTPUT_RAW);

                return $exitCode;
            },
            'messenger:setup-transports' => static function (OutputInterface $console) use ($messengerExitCode): int {
                $console->writeln('Messenger setup');

                return $messengerExitCode;
            },
        ])));
        $this->loginAsAdmin();
        $token = $this->Client->request('GET', '/update')->filter('input[name="_token"]')->attr('value');

        return $this->Client->request('POST', '/update/start', [
            '_token' => $token,
        ]);
    }

    /**
     * @param array<string, Closure> $commands
     */
    private function createKernelWithCommands(array $commands): KernelInterface
    {
        $factories = [];
        foreach ($commands as $name => $code) {
            $factories[$name] = static fn (): Command => new Command($name)
                ->addOption('em', mode: InputOption::VALUE_REQUIRED)
                ->setCode($code);
        }

        $container = new Container();
        $container->set('event_dispatcher', new EventDispatcher());
        $container->set('console.command_loader', new FactoryCommandLoader($factories));
        $kernel = $this->createStub(KernelInterface::class);
        $kernel->method('getContainer')->willReturn($container);

        return $kernel;
    }

    private function loginAsAdmin(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');
    }
}
