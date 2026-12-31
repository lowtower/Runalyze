<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Component\Account\FirstAdministrator;
use App\Component\Account\UserRole;
use App\Entity\Account;
use App\Repository\AccountRepository;
use App\Services\WritableDirectories;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\KernelInterface;

#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
#[Group('requiresClient')]
final class InstallRecoveryTest extends KernelTestCase
{
    private const string PASSWORD = 'fixture-only-setup-password';

    #[WithEnvironmentVariable('TEST_SQLITE_PATH', '')]
    #[WithEnvironmentVariable('INSTALL_SETUP_SECRET_FILE', '')]
    #[WithEnvironmentVariable('UPDATE_DISABLED', 'no')]
    public function testUnavailableDatabaseIsReportedWithoutConnectionDetails(): void
    {
        $root = sys_get_temp_dir() . '/install-unavailable-' . bin2hex(random_bytes(8));
        new Filesystem()->mkdir($root);
        $database = $root . '/missing/fixture-only-database.db';
        $secretFile = $root . '/setup-key';
        file_put_contents($secretFile, 'fixture-only-setup-key-00000000000000000000');
        $_ENV['TEST_SQLITE_PATH'] = $database;
        $_ENV['INSTALL_SETUP_SECRET_FILE'] = $secretFile;
        $passwordFile = $root . '/password';
        file_put_contents($passwordFile, self::PASSWORD);

        try {
            $kernel = self::bootKernel();
            $this->assertSame($database, self::getContainer()->get(Connection::class)->getParams()['path']);
            $application = new Application($kernel);

            $check = new CommandTester($application->get('runalyze:install:check'));
            $this->assertSame(Command::FAILURE, $check->execute([]));
            $this->assertSafeDatabaseError($check->getDisplay());

            $installer = new CommandTester($application->get('runalyze:install'));
            $this->assertSame(Command::FAILURE, $installer->execute([
                '--dry-run' => true,
            ]));
            $this->assertSafeDatabaseError($installer->getDisplay());

            $admin = new CommandTester($application->get('runalyze:install:admin'));
            $this->assertSame(Command::FAILURE, $admin->execute($this->credentials($passwordFile)));
            $this->assertSafeDatabaseError($admin->getDisplay());

            $client = new KernelBrowser($kernel);
            $client->disableReboot();
            $client->request('GET', '/install');
            $this->assertSame(503, $client->getResponse()->getStatusCode());
            $this->assertStringNotContainsString('fixture-only-database.db', (string) $client->getResponse()->getContent());
            $this->assertStringNotContainsString('fixture-only-setup-key', (string) $client->getResponse()->getContent());
        } finally {
            self::ensureKernelShutdown();
            new Filesystem()->remove($root);
        }
    }

    #[DataProvider('installationCommands')]
    #[WithEnvironmentVariable('TEST_SQLITE_PATH', '')]
    public function testFailedAdministratorTransactionCanBeRetried(string $command): void
    {
        $root = sys_get_temp_dir() . '/install-recovery-' . bin2hex(random_bytes(8));
        new Filesystem()->mkdir($root);
        $database = $root . '/database.db';
        $_ENV['TEST_SQLITE_PATH'] = $database;
        $passwordFile = $root . '/password';
        file_put_contents($passwordFile, self::PASSWORD);

        try {
            [$kernel, $connection] = $this->preparePendingSetup($database);
            $application = new Application($kernel);
            $options = $this->credentials($passwordFile);
            if ($command === 'runalyze:install') {
                $options['--skip'] = ['filesystem'];
            }
            $tester = new CommandTester($application->get($command));
            $this->assertSame(Command::FAILURE, $tester->execute($options, [
                'interactive' => false,
            ]));
            $this->assertStringContainsString('Could not create the first administrator', $tester->getDisplay());
            $this->assertStringNotContainsString('fixture-only-database-error', $tester->getDisplay());
            $this->assertStringNotContainsString(self::PASSWORD, $tester->getDisplay());
            $this->assertRolledBack($connection);
            $connection->executeStatement('DROP TRIGGER reject_initial_sport');

            self::ensureKernelShutdown();
            $application = new Application(self::bootKernel());
            $this->assertTrue(self::getContainer()->get(FirstAdministrator::class)->isPending());
            $retry = new CommandTester($application->get('runalyze:install'));
            $this->assertSame(Command::SUCCESS, $retry->execute($this->credentials($passwordFile) + [
                '--skip' => ['filesystem'],
            ], [
                'interactive' => false,
            ]));
            $accounts = self::getContainer()->get(AccountRepository::class);
            $account = $accounts->findForUsername('first-owner');
            $this->assertInstanceOf(Account::class, $account);
            $this->assertSame(UserRole::Admin, $account->getRole());
            $this->assertTrue($account->isEnabled());
            $this->assertSame(1, $accounts->count([]));
            $this->assertFalse(self::getContainer()->get(FirstAdministrator::class)->isPending());
            $connection = self::getContainer()->get(Connection::class);
            $this->assertSame(42, (int) $connection->fetchOne('SELECT id FROM runalyze_retry_marker'));
            $this->assertSame(5, (int) $connection->fetchOne('SELECT COUNT(*) FROM runalyze_sport'));
        } finally {
            self::ensureKernelShutdown();
            new Filesystem()->remove($root);
        }
    }

    #[WithEnvironmentVariable('TEST_SQLITE_PATH', '')]
    #[WithEnvironmentVariable('INSTALL_SETUP_SECRET_FILE', '')]
    #[WithEnvironmentVariable('UPDATE_DISABLED', 'no')]
    public function testBrowserCanRetryAfterFailedAdministratorTransaction(): void
    {
        $root = sys_get_temp_dir() . '/browser-recovery-' . bin2hex(random_bytes(8));
        new Filesystem()->mkdir($root);
        $database = $root . '/database.db';
        $_ENV['TEST_SQLITE_PATH'] = $database;
        $secretFile = $root . '/setup-key';
        $secret = 'fixture-only-setup-key-00000000000000000000';
        file_put_contents($secretFile, $secret);
        $_ENV['INSTALL_SETUP_SECRET_FILE'] = $secretFile;

        try {
            [$kernel, $connection] = $this->preparePendingSetup($database);
            $client = new KernelBrowser($kernel);
            $client->disableReboot();
            $page = $client->request('GET', '/install');
            $this->assertSame(200, $client->getResponse()->getStatusCode());
            $details = [
                'first_administrator[setupSecret]' => $secret,
                'first_administrator[username]' => 'first-owner',
                'first_administrator[mail]' => 'first-owner@example.test',
                'first_administrator[plainPassword][first]' => self::PASSWORD,
                'first_administrator[plainPassword][second]' => self::PASSWORD,
            ];
            $client->submit($page->filter('form')->form(), $details);
            $this->assertSame(422, $client->getResponse()->getStatusCode());
            $content = (string) $client->getResponse()->getContent();
            $this->assertStringContainsString('Could not create the first administrator', $content);
            $this->assertStringNotContainsString('fixture-only-database-error', $content);
            $this->assertStringNotContainsString(self::PASSWORD, $content);
            $this->assertStringNotContainsString($secret, $content);
            $this->assertRolledBack($connection);
            $connection->executeStatement('DROP TRIGGER reject_initial_sport');

            self::ensureKernelShutdown();
            $client = new KernelBrowser(self::bootKernel());
            $client->disableReboot();
            $page = $client->request('GET', '/install');
            $this->assertSame(200, $client->getResponse()->getStatusCode());
            $client->submit($page->filter('form')->form(), $details);
            $this->assertSame(302, $client->getResponse()->getStatusCode());
            $this->assertSame('/install/finish', $client->getResponse()->headers->get('Location'));
            $this->assertFalse(self::getContainer()->get(FirstAdministrator::class)->isPending());
            $this->assertSame(1, self::getContainer()->get(AccountRepository::class)->count([]));
        } finally {
            self::ensureKernelShutdown();
            new Filesystem()->remove($root);
        }
    }

    /**
     * @return array{KernelInterface, Connection}
     */
    private function preparePendingSetup(string $database): array
    {
        $kernel = self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        $this->assertSame($database, $connection->getParams()['path']);
        $application = new Application($kernel);
        $this->assertSame(Command::SUCCESS, new CommandTester($application->get('doctrine:schema:create'))->execute([]));
        self::getContainer()->get(FirstAdministrator::class)->prepare();
        foreach (WritableDirectories::REQUIRED as $directory) {
            new Filesystem()->mkdir($this->getContainer()->getParameter('kernel.project_dir') . '/' . $directory);
        }

        // Registration flushes the account and equipment before adding sports.
        $connection->executeStatement("CREATE TRIGGER reject_initial_sport BEFORE INSERT ON runalyze_sport BEGIN SELECT RAISE(ABORT, 'fixture-only-database-error'); END");
        $connection->executeStatement('CREATE TABLE runalyze_retry_marker (id INT NOT NULL)');
        $connection->executeStatement('INSERT INTO runalyze_retry_marker (id) VALUES (42)');

        return [$kernel, $connection];
    }

    private function assertRolledBack(Connection $connection): void
    {
        $this->assertFalse($connection->isTransactionActive());
        $this->assertSame(1, (int) $connection->fetchOne('SELECT pending FROM runalyze_installation WHERE id = 1'));
        foreach (['account', 'equipment_type', 'plugin', 'sport', 'conf'] as $table) {
            $this->assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM runalyze_' . $table), $table);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function installationCommands(): iterable
    {
        yield 'unified install' => ['runalyze:install'];
        yield 'first administrator command' => ['runalyze:install:admin'];
    }

    /**
     * @return array<string, string>
     */
    private function credentials(string $passwordFile): array
    {
        return [
            '--username' => 'first-owner',
            '--email' => 'first-owner@example.test',
            '--password-file' => $passwordFile,
        ];
    }

    private function assertSafeDatabaseError(string $output): void
    {
        $this->assertStringContainsString('Could not inspect the database', $output);
        $this->assertStringNotContainsString('fixture-only-database.db', $output);
        $this->assertStringNotContainsString(self::PASSWORD, $output);
    }
}
