<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\UpdateCommand;
use App\Component\Installation\ApplicationUpdater;
use App\Console\ConsoleCommandRunner;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\CommandLoader\FactoryCommandLoader;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[Group('default')]
final class UpdateCommandTest extends TestCase
{
    public function testPreviewReadsMigrationStatusAndListWithoutUpdating(): void
    {
        $tester = $this->tester();
        $this->assertSame(Command::SUCCESS, $tester->execute([
            '--dry-run' => true,
        ]));
        $output = $tester->getDisplay();
        $this->assertStringContainsString('Preview only', $output);
        $this->assertStringContainsString('doctrine:migrations:status', $output);
        $this->assertStringContainsString('doctrine:migrations:list', $output);
        $this->assertStringNotContainsString('doctrine:migrations:migrate', $output);
        $this->assertStringNotContainsString('messenger:setup-transports', $output);
        $this->assertStringNotContainsString('cache:clear', $output);
    }

    public function testUnavailableMigrationStatusFailsPreviewWithoutListing(): void
    {
        $tester = $this->tester([
            'doctrine:migrations:status' => Command::FAILURE,
        ]);
        $this->assertSame(Command::FAILURE, $tester->execute([
            '--dry-run' => true,
        ]));
        $this->assertStringNotContainsString('doctrine:migrations:list', $tester->getDisplay());
        $this->assertStringNotContainsString('doctrine:migrations:migrate', $tester->getDisplay());
    }

    public function testDecliningTheInteractiveUpdateDoesNotRunCommands(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['no']);
        $this->assertSame(Command::FAILURE, $tester->execute([], [
            'interactive' => true,
        ]));
        $this->assertStringContainsString('Update cancelled', $tester->getDisplay());
        $this->assertStringNotContainsString('doctrine:migrations:migrate', $tester->getDisplay());
    }

    public function testUpdateRunsMigrationsBeforeMessenger(): void
    {
        $tester = $this->tester();
        $this->assertSame(Command::SUCCESS, $tester->execute([], [
            'interactive' => false,
        ]));
        $this->assertSame("doctrine:migrations:migrate\nmessenger:setup-transports\n", $tester->getDisplay());
    }

    public function testFailedMigrationStopsBeforeMessengerAndReleasesTheLock(): void
    {
        $factory = new LockFactory(new InMemoryStore());
        $tester = $this->tester([
            'doctrine:migrations:migrate' => Command::FAILURE,
        ], $factory);
        $this->assertSame(Command::FAILURE, $tester->execute([], [
            'interactive' => false,
        ]));
        $this->assertStringContainsString('doctrine:migrations:migrate', $tester->getDisplay());
        $this->assertStringNotContainsString('messenger:setup-transports', $tester->getDisplay());

        $lock = $factory->createLock('runalyze-database-update');
        $this->assertTrue($lock->acquire());
        $lock->release();
    }

    public function testMessengerFailureIsReportedByTheUpdate(): void
    {
        $tester = $this->tester([
            'messenger:setup-transports' => Command::FAILURE,
        ]);
        $this->assertSame(Command::FAILURE, $tester->execute([], [
            'interactive' => false,
        ]));
        $this->assertStringContainsString('messenger:setup-transports', $tester->getDisplay());
    }

    public function testConcurrentUpdateDoesNotRunAnyCommand(): void
    {
        $factory = new LockFactory(new InMemoryStore());
        $lock = $factory->createLock('runalyze-database-update');
        $this->assertTrue($lock->acquire());

        try {
            $tester = $this->tester([], $factory);
            $this->assertSame(Command::FAILURE, $tester->execute([], [
                'interactive' => false,
            ]));
            $this->assertStringContainsString('already running', $tester->getDisplay());
            $this->assertStringNotContainsString('doctrine:migrations:migrate', $tester->getDisplay());
        } finally {
            $lock->release();
        }
    }

    /**
     * @param array<string, int> $results
     */
    private function tester(array $results = [], ?LockFactory $lockFactory = null): CommandTester
    {
        $factories = [];
        foreach ($results + [
            'doctrine:migrations:status' => Command::SUCCESS,
            'doctrine:migrations:list' => Command::SUCCESS,
            'doctrine:migrations:migrate' => Command::SUCCESS,
            'messenger:setup-transports' => Command::SUCCESS,
        ] as $name => $result) {
            $factories[$name] = static fn (): Command => new Command($name)
                ->addOption('em', mode: InputOption::VALUE_REQUIRED)
                ->setCode(static function (OutputInterface $output) use ($name, $result): int {
                    $output->writeln($name);

                    return $result;
                });
        }

        $container = new Container();
        $container->set('event_dispatcher', new EventDispatcher());
        $container->set('console.command_loader', new FactoryCommandLoader($factories));
        $kernel = $this->createStub(KernelInterface::class);
        $kernel->method('getContainer')->willReturn($container);
        $command = new UpdateCommand(new ApplicationUpdater(
            new ConsoleCommandRunner($kernel),
            $lockFactory ?? new LockFactory(new InMemoryStore()),
        ));
        $application = new Application();
        $application->addCommand($command->__invoke(...));

        return new CommandTester($application->get('runalyze:update'));
    }
}
