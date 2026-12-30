<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Component\Account\FirstAdministrator;
use App\Component\Account\UserRole;
use App\Component\Installation\DatabaseInitializer;
use App\Component\Installation\InstallationFailed;
use App\Component\Installation\InstallationRequirements;
use App\Component\Installation\SchemaSqlReader;
use App\Console\ConsoleCommandRunner;
use App\Entity\Account;
use App\Repository\AccountRepository;
use App\Services\WritableDirectories;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
final class InstallDatabaseCommandTest extends KernelTestCase
{
    protected Connection $Connection;

    protected string $DatabasePrefix;

    protected function setUp(): void
    {
        self::bootKernel([
            'environment' => 'test_empty',
        ]);

        $this->Connection = self::getContainer()->get(Connection::class);
        $this->DatabasePrefix = self::getContainer()->getParameter('database_prefix');

        $this->dropAllTables();
        $project = self::getContainer()->getParameter('kernel.project_dir');
        foreach (WritableDirectories::REQUIRED as $directory) {
            new Filesystem()->mkdir($project . '/' . $directory);
        }
    }

    protected function tearDown(): void
    {
        $this->dropAllTables();

        parent::tearDown();
    }

    protected function dropAllTables(): void
    {
        $query = 'SHOW TABLES LIKE "' . $this->DatabasePrefix . '%"';
        $tables = $this->Connection->executeQuery($query)
            ->fetchFirstColumn();
        if ($this->Connection->createSchemaManager()->tablesExist(['messenger_messages'])) {
            $tables[] = 'messenger_messages';
        }

        if ($tables === []) {
            return;
        }

        $this->Connection->executeStatement('SET foreign_key_checks = 0');
        try {
            foreach ($tables as $table) {
                $quotedTable = $this->Connection->quoteSingleIdentifier($table);
                $this->Connection->executeStatement('DROP TABLE ' . $quotedTable);
            }
        } finally {
            $this->Connection->executeStatement('SET foreign_key_checks = 1');
        }
    }

    public function testMissingStructureFileStopsBeforeExecutingSql(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->never())->method('executeStatement');
        $initializer = $this->initializer($connection, __DIR__);

        $this->expectException(InstallationFailed::class);
        $this->expectExceptionMessageIsOrContains('contains no executable statements');
        $initializer->initialize(false);
    }

    public function testIncompleteDumpIsRejectedBeforeExecutingTheFirstStatement(): void
    {
        $root = sys_get_temp_dir() . '/runalyze-incomplete-' . bin2hex(random_bytes(8));
        $filesystem = new Filesystem();
        $filesystem->dumpFile($root . '/' . DatabaseInitializer::DATABASE_STRUCTURE_FILE, "CREATE TABLE runalyze_first (id INT);\nCREATE TABLE runalyze_second (");
        try {
            $this->initializer($this->Connection, $root)->initialize(true);
            $this->fail('An incomplete schema was accepted.');
        } catch (InstallationFailed $failure) {
            $this->assertStringContainsString('incomplete statement', $failure->getMessage());
            $this->assertSame([], $this->Connection->createSchemaManager()->listTableNames());
        } finally {
            $filesystem->remove($root);
        }
    }

    public function testFailureAfterCommittedDdlCannotResumeAsAnAdministratorSetup(): void
    {
        $root = sys_get_temp_dir() . '/runalyze-incomplete-' . bin2hex(random_bytes(8));
        $filesystem = new Filesystem();
        $filesystem->dumpFile($root . '/' . DatabaseInitializer::DATABASE_STRUCTURE_FILE, "CREATE TABLE runalyze_first (id INT);\nINSERT INTO runalyze_missing VALUES (1);");
        try {
            $this->initializer($this->Connection, $root)->initialize(true);
            $this->fail('The schema import should have stopped.');
        } catch (InstallationFailed $failure) {
            $this->assertStringContainsString('import', $failure->getMessage());
            $this->assertTrue($this->Connection->createSchemaManager()->tablesExist(['runalyze_first']));
            $this->assertFalse(self::getContainer()->get(FirstAdministrator::class)->isPending());
            $this->assertFalse(self::getContainer()->get(InstallationRequirements::class)->hasUnusedPrefix());
        } finally {
            $filesystem->remove($root);
        }
    }

    private function initializer(Connection $connection, string $root): DatabaseInitializer
    {
        return new DatabaseInitializer(
            $connection,
            $root,
            $this->DatabasePrefix,
            self::getContainer()->get(FirstAdministrator::class),
            self::getContainer()->get(InstallationRequirements::class),
            self::getContainer()->get(LockFactory::class),
            self::getContainer()->get(ConsoleCommandRunner::class),
            new SchemaSqlReader(),
        );
    }

    public function testStatementsWithUmlautsAreRead(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'sql');
        $statements = [
            "INSERT INTO `test_tag` (`tag`) VALUES ('Köln');",
            "INSERT INTO `test_tag` (`tag`) VALUES ('Bonn');",
        ];
        file_put_contents($file, str_replace('test_', 'runalyze_', implode(PHP_EOL, $statements)));

        try {
            $this->assertSame($statements, new SchemaSqlReader()->read($file, 'test_'));
        } finally {
            unlink($file);
        }
    }

    public function testExecute(): void
    {
        $this->assertInstanceOf(KernelInterface::class, self::$kernel);
        $application = new Application(self::$kernel);

        $command = $application->find('runalyze:install:database');
        $commandTester = new CommandTester($command);
        $commandTester->execute([]);

        $query = 'SHOW TABLES LIKE "' . $this->DatabasePrefix . '%"';
        $tableCount = count($this->Connection->executeQuery($query)->fetchAllAssociative());

        $this->assertSame(28, $tableCount);
        $this->assertStringContainsString('Database has been successfully initialized.', $commandTester->getDisplay());
    }

    public function testMariaDbPrefixCheckTreatsUnderscoresLiterallyAndProtectsViews(): void
    {
        $this->assertInstanceOf(KernelInterface::class, self::$kernel);
        $application = new Application(self::$kernel);
        $check = new CommandTester($application->get('runalyze:install:check'));
        $database = new CommandTester($application->get('runalyze:install:database'));
        $this->Connection->executeStatement('CREATE TABLE runalyzeXexample (id INT)');

        try {
            $check->execute([]);
            $check->assertCommandIsSuccessful();
            $this->Connection->executeStatement('CREATE VIEW runalyze_example AS SELECT id FROM runalyzeXexample');
            $exitCode = $check->execute([]);
            $this->assertSame(Command::FAILURE, $exitCode);
            $this->assertSame(Command::FAILURE, $database->execute([
                '--prepare-admin' => true,
            ]));
            $this->assertFalse($this->Connection->createSchemaManager()->tablesExist(['runalyze_account']));
        } finally {
            $this->Connection->executeStatement('DROP VIEW IF EXISTS runalyze_example');
            $this->Connection->executeStatement('DROP TABLE runalyzeXexample');
        }
    }

    public function testAdminValidationRejectsInvalidInputBeforeCreatingTables(): void
    {
        $this->assertInstanceOf(KernelInterface::class, self::$kernel);
        $admin = new CommandTester(new Application(self::$kernel)->get('runalyze:install:admin'));
        $input = [
            '--validate-only' => true,
            '--username' => 'first-admin',
            '--email' => 'operator@example.org',
        ];

        $this->assertSame(Command::INVALID, $admin->execute($input));
        $passwordFile = (string) tempnam(sys_get_temp_dir(), 'runalyze-admin-');
        try {
            file_put_contents($passwordFile, 'short42');
            $this->assertSame(Command::INVALID, $admin->execute($input + [
                '--password-file' => $passwordFile,
            ]));
            $this->assertStringNotContainsString('short42', $admin->getDisplay());
            $this->assertSame([], $this->Connection->createSchemaManager()->listTableNames());
        } finally {
            unlink($passwordFile);
        }
    }

    public function testConcurrentSetupStopsBeforeImportingTheSchema(): void
    {
        $this->assertInstanceOf(KernelInterface::class, self::$kernel);
        $database = new CommandTester(new Application(self::$kernel)->get('runalyze:install:database'));
        $lock = self::getContainer()->get(LockFactory::class)->createLock('runalyze-initialize-database');
        $this->assertTrue($lock->acquire());

        try {
            $this->assertSame(Command::FAILURE, $database->execute([
                '--prepare-admin' => true,
            ]));
            $this->assertStringContainsString('Another installation', $database->getDisplay());
            $exitCode = $database->execute([]);
            $this->assertSame(Command::FAILURE, $exitCode);
            $this->assertSame([], $this->Connection->createSchemaManager()->listTableNames());
        } finally {
            $lock->release();
        }
    }

    public function testPreviewAndInvalidCredentialsLeaveAnEmptySchemaUntouched(): void
    {
        $this->assertInstanceOf(KernelInterface::class, self::$kernel);
        $install = new CommandTester(new Application(self::$kernel)->get('runalyze:install'));
        $this->assertSame(Command::SUCCESS, $install->execute([
            '--dry-run' => true,
        ]));
        $this->assertStringContainsString('Initialize the database', $install->getDisplay());
        $this->assertStringContainsString('Messenger', $install->getDisplay());
        $this->assertStringContainsString('administrator', $install->getDisplay());
        $this->assertSame([], $this->Connection->createSchemaManager()->listTableNames());

        $file = (string) tempnam(sys_get_temp_dir(), 'runalyze-password-');
        try {
            file_put_contents($file, 'short42');
            $this->assertSame(Command::INVALID, $install->execute([
                '--username' => 'owner',
                '--email' => 'owner@example.org',
                '--password-file' => $file,
            ]));
            $this->assertStringNotContainsString('short42', $install->getDisplay());
            $this->assertSame([], $this->Connection->createSchemaManager()->listTableNames());
        } finally {
            unlink($file);
        }
    }

    public function testInteractiveInstallSetsUpMessengerAndCannotReplaceAnExistingAdministrator(): void
    {
        $this->assertInstanceOf(KernelInterface::class, self::$kernel);
        $install = new CommandTester(new Application(self::$kernel)->get('runalyze:install'));
        $install->setInputs(['owner', 'owner@example.org', 'fixture-only-password', 'fixture-only-password']);
        $this->assertSame(Command::SUCCESS, $install->execute([
            '--skip' => ['filesystem'],
        ], [
            'interactive' => true,
        ]));
        $this->assertStringNotContainsString('fixture-only-password', $install->getDisplay());
        $this->assertTrue($this->Connection->createSchemaManager()->tablesExist(['messenger_messages']));
        $accounts = self::getContainer()->get(AccountRepository::class);
        $owner = $accounts->findForUsername('owner');
        $this->assertInstanceOf(Account::class, $owner);
        $this->assertSame(UserRole::Admin, $owner->getRole());
        $this->assertTrue($owner->isEnabled());

        $install->setInputs(['other', 'other@example.org', 'new-owner-password', 'new-owner-password']);
        $this->assertSame(Command::FAILURE, $install->execute([
            '--skip' => ['check', 'filesystem'],
        ], [
            'interactive' => true,
        ]));
        $this->assertSame(1, $accounts->count([]));
        $this->assertNull($accounts->findForUsername('other'));
    }

    public function testUnattendedInstallResumesOnlyThePendingAdministratorSetup(): void
    {
        $this->assertInstanceOf(KernelInterface::class, self::$kernel);
        $application = new Application(self::$kernel);
        $database = new CommandTester($application->get('runalyze:install:database'));
        $this->assertSame(Command::SUCCESS, $database->execute([
            '--prepare-admin' => true,
        ]));
        $this->Connection->executeStatement('DROP TABLE messenger_messages');
        $install = new CommandTester($application->get('runalyze:install'));
        $this->assertSame(Command::SUCCESS, $install->execute([
            '--dry-run' => true,
        ]));
        $this->assertStringNotContainsString('Initialize the database', $install->getDisplay());
        $this->assertFalse($this->Connection->createSchemaManager()->tablesExist(['messenger_messages']));
        $this->assertTrue(self::getContainer()->get(FirstAdministrator::class)->isPending());

        $file = (string) tempnam(sys_get_temp_dir(), 'runalyze-password-');
        try {
            file_put_contents($file, "fixture-only-password\n");
            $this->assertSame(Command::SUCCESS, $install->execute([
                '--username' => 'owner',
                '--email' => 'owner@example.org',
                '--password-file' => $file,
                '--skip' => ['filesystem'],
            ], [
                'interactive' => false,
            ]));
            $this->assertFalse(self::getContainer()->get(FirstAdministrator::class)->isPending());
            $this->assertTrue($this->Connection->createSchemaManager()->tablesExist(['messenger_messages']));
            $this->assertSame(1, self::getContainer()->get(AccountRepository::class)->count([]));
        } finally {
            unlink($file);
        }
    }

    #[WithEnvironmentVariable('USER_CAN_REGISTER', 'true')]
    #[WithEnvironmentVariable('USER_DISABLE_ACCOUNT_ACTIVATION', 'true')]
    #[WithEnvironmentVariable('INSTALL_SETUP_SECRET_FILE', '')]
    public function testDevelopmentInstallSkipsTheAdministratorWithoutLeavingSetupPending(): void
    {
        $this->assertInstanceOf(KernelInterface::class, self::$kernel);
        $install = new CommandTester(new Application(self::$kernel)->get('runalyze:install'));
        $this->assertSame(Command::SUCCESS, $install->execute([
            '--skip' => ['admin', 'filesystem'],
        ], [
            'interactive' => false,
        ]));
        $this->assertTrue($this->Connection->createSchemaManager()->tablesExist(['messenger_messages']));
        $this->assertFalse(self::getContainer()->get(FirstAdministrator::class)->isPending());
        $accounts = self::getContainer()->get(AccountRepository::class);
        $this->assertSame(0, $accounts->count([]));

        $this->assertInstanceOf(KernelInterface::class, self::$kernel);
        $client = new KernelBrowser(self::$kernel);
        $client->disableReboot();
        $page = $client->request('GET', '/en/register');
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $client->submit($page->filter('form[name="registration"]')->form(), [
            'registration[username]' => 'dev-runner',
            'registration[mail]' => 'dev-runner@example.test',
            'registration[plainPassword]' => 'fixture-only-password',
            'registration[termsAccepted]' => true,
            'registration[textTimezone]' => 'Europe/Berlin',
        ]);
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $account = $accounts->findForUsername('dev-runner');
        $this->assertInstanceOf(Account::class, $account);
        $this->assertTrue($account->isEnabled());
        $this->assertSame(UserRole::User, $account->getRole());
        $this->assertSame(1, $accounts->count([]));
    }

    public function testFreshSetupCreatesOneActiveAdministratorWithDefaults(): void
    {
        $this->assertInstanceOf(KernelInterface::class, self::$kernel);
        $application = new Application(self::$kernel);
        $installDatabase = new CommandTester($application->find('runalyze:install:database'));
        $installAdmin = new CommandTester($application->find('runalyze:install:admin'));
        $passwordFile = (string) tempnam(sys_get_temp_dir(), 'runalyze-admin-');
        file_put_contents($passwordFile, "fixture-only-admin-password\n");

        try {
            $input = [
                '--username' => 'first-admin',
                '--email' => 'operator@example.org',
                '--password-file' => $passwordFile,
            ];
            $installAdmin->execute($input + [
                '--validate-only' => true,
            ]);
            $installAdmin->assertCommandIsSuccessful();
            $this->assertSame([], $this->Connection->createSchemaManager()->listTableNames());

            $installDatabase->execute([
                '--prepare-admin' => true,
            ]);
            $installDatabase->assertCommandIsSuccessful();
            $installAdmin->execute($input);
            $installAdmin->assertCommandIsSuccessful();

            $accounts = self::getContainer()->get(AccountRepository::class);
            $account = $accounts->findForUsername('first-admin');
            $this->assertInstanceOf(Account::class, $account);
            $this->assertSame(UserRole::Admin, $account->getRole());
            $this->assertTrue($account->isEnabled());
            $this->assertGreaterThan(0, $account->getSports()->count());
            $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
            $this->assertTrue($hasher->isPasswordValid($account, 'fixture-only-admin-password'));

            $this->assertSame(Command::FAILURE, $installAdmin->execute(array_replace($input, [
                '--username' => 'second-admin',
            ])));
            $this->assertSame(1, $accounts->count([]));
        } finally {
            unlink($passwordFile);
        }
    }

    #[WithEnvironmentVariable('UPDATE_DISABLED', 'no')]
    #[WithEnvironmentVariable('INSTALL_SETUP_SECRET_FILE', '')]
    #[WithEnvironmentVariable('USER_CAN_REGISTER', 'false')]
    public function testBrowserInstallerCreatesAdministratorAndSignsInWithNormalLogin(): void
    {
        $setupSecretFile = (string) tempnam(sys_get_temp_dir(), 'runalyze-setup-');
        file_put_contents($setupSecretFile, 'fixture-setup-key-00000000000000000000');
        $_ENV['INSTALL_SETUP_SECRET_FILE'] = $setupSecretFile;

        try {
            $this->assertInstanceOf(KernelInterface::class, self::$kernel);
            $client = new KernelBrowser(self::$kernel);
            $client->disableReboot();

            $page = $client->request('GET', '/install');
            $this->assertSame(200, $client->getResponse()->getStatusCode());

            $details = [
                'first_administrator[setupSecret]' => 'fixture-setup-key-00000000000000000000',
                'first_administrator[username]' => 'web-admin',
                'first_administrator[mail]' => 'web-admin@example.org',
                'first_administrator[plainPassword][first]' => 'fixture-only-admin-password',
                'first_administrator[plainPassword][second]' => 'fixture-only-admin-password',
            ];
            $client->request('POST', '/install/start', [
                'first_administrator' => [
                    'setupSecret' => 'fixture-setup-key-00000000000000000000',
                    'username' => 'web-admin',
                    'mail' => 'web-admin@example.org',
                    'plainPassword' => [
                        'first' => 'fixture-only-admin-password',
                        'second' => 'fixture-only-admin-password',
                    ],
                ],
            ]);
            $this->assertSame(422, $client->getResponse()->getStatusCode());
            $this->assertSame([], $this->Connection->createSchemaManager()->listTableNames());

            $client->submit($page->filter('form')->form(), array_replace($details, [
                'first_administrator[setupSecret]' => 'incorrect-key',
            ]));
            $this->assertSame(422, $client->getResponse()->getStatusCode());
            $this->assertSame([], $this->Connection->createSchemaManager()->listTableNames());

            $client->submit($page->filter('form')->form(), $details);
            $this->assertSame(302, $client->getResponse()->getStatusCode());
            $this->assertSame('/install/finish', $client->getResponse()->headers->get('Location'));

            $this->assertTrue($this->Connection->createSchemaManager()->tablesExist(['messenger_messages']));
            $finished = $client->followRedirect();
            $this->assertGreaterThan(0, $finished->filter('.console-output span[style^="color"]')->count());
            $login = $client->click($finished->filter('a[href$="/login"]')->link());
            $client->submit($login->filter('form')->form(), [
                '_username' => 'web-admin',
                '_password' => 'fixture-only-admin-password',
            ], [
                'HTTP_SEC_FETCH_SITE' => 'same-origin',
            ]);
            $this->assertSame(302, $client->getResponse()->getStatusCode());
            $client->request('GET', '/admin/accounts');
            $this->assertSame(200, $client->getResponse()->getStatusCode());

            $this->assertInstanceOf(KernelInterface::class, self::$kernel);
            $freshClient = new KernelBrowser(self::$kernel);
            $freshClient->disableReboot();
            $freshClient->request('GET', '/install');
            $this->assertSame(404, $freshClient->getResponse()->getStatusCode());
        } finally {
            unlink($setupSecretFile);
        }
    }

    public function testExistingSchemaBlocksBothDatabaseModesAndReleasesTheLock(): void
    {
        $this->assertInstanceOf(KernelInterface::class, self::$kernel);
        $database = new CommandTester(new Application(self::$kernel)->get('runalyze:install:database'));
        $this->Connection->executeStatement('CREATE TABLE runalyze_incomplete (id INT)');
        $this->Connection->executeStatement('INSERT INTO runalyze_incomplete VALUES (42)');

        $exitCode = $database->execute([]);
        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(Command::FAILURE, $database->execute([
            '--prepare-admin' => true,
        ]));
        $this->assertSame(42, (int) $this->Connection->fetchOne('SELECT id FROM runalyze_incomplete'));
        $this->assertFalse($this->Connection->createSchemaManager()->tablesExist(['runalyze_account']));
        $this->assertFalse(self::getContainer()->get(FirstAdministrator::class)->isPending());

        $this->Connection->executeStatement('DROP TABLE runalyze_incomplete');
        $database->execute([]);
        $database->assertCommandIsSuccessful();
        $this->assertFalse(self::getContainer()->get(FirstAdministrator::class)->isPending());
    }
}
