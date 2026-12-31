<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\ScheduledCleanupCommand;
use App\Console\ConsoleCommandRunner;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\CommandLoader\FactoryCommandLoader;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\KernelInterface;

final class ScheduledCleanupCommandTest extends TestCase
{
    /**
     * @param array<string, int> $results
     */
    private function tester(array $results = []): CommandTester
    {
        $factories = [];
        foreach ($results + [
            'runalyze:cleanup:backups' => Command::SUCCESS,
            'runalyze:cleanup:posters' => Command::SUCCESS,
            'runalyze:cleanup:imports' => Command::SUCCESS,
            'runalyze:cleanup:registrations' => Command::SUCCESS,
            'runalyze:notifications:clear' => Command::SUCCESS,
            'cache:pool:prune' => Command::SUCCESS,
        ] as $name => $result) {
            $factories[$name] = static fn (): Command => new Command($name)
                ->addArgument('days', InputArgument::OPTIONAL)
                ->setCode(static function (InputInterface $input, OutputInterface $output) use ($name, $result): int {
                    $output->writeln(trim($name . ' ' . $input->getArgument('days')));

                    if ($result === -1) {
                        throw new \RuntimeException('Fixture cleanup failure');
                    }

                    return $result;
                });
        }

        $container = new Container();
        $container->set('event_dispatcher', new EventDispatcher());
        $container->set('console.command_loader', new FactoryCommandLoader($factories));
        $kernel = $this->createStub(KernelInterface::class);
        $kernel->method('getContainer')->willReturn($container);
        $command = new ScheduledCleanupCommand(new ConsoleCommandRunner($kernel));
        $application = new Application();
        $application->addCommand($command->__invoke(...));

        return new CommandTester($application->get('runalyze:cleanup'));
    }

    public function testRunsAllScheduledJobs(): void
    {
        $tester = $this->tester();
        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertSame("runalyze:cleanup:backups\nrunalyze:cleanup:posters\nrunalyze:cleanup:imports 7\nrunalyze:cleanup:registrations\nrunalyze:notifications:clear\ncache:pool:prune\n", $tester->getDisplay());
    }

    public function testQuietExecutionHasNoRoutineOutput(): void
    {
        $tester = $this->tester();
        $this->assertSame(Command::SUCCESS, $tester->execute([], [
            'verbosity' => OutputInterface::VERBOSITY_QUIET,
        ]));
        $this->assertSame('', $tester->getDisplay());
    }

    public function testFailureDoesNotSkipOtherJobs(): void
    {
        $tester = $this->tester([
            'runalyze:cleanup:backups' => Command::FAILURE,
        ]);
        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('runalyze:cleanup:imports 7', $tester->getDisplay());
        $this->assertStringContainsString('cache:pool:prune', $tester->getDisplay());
    }

    public function testExceptionDoesNotSkipOtherJobs(): void
    {
        $tester = $this->tester([
            'runalyze:cleanup:backups' => -1,
        ]);
        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('runalyze:cleanup:imports 7', $tester->getDisplay());
        $this->assertStringContainsString('cache:pool:prune', $tester->getDisplay());
    }
}
