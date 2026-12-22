<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Console;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Runs console commands from web requests, for the installer and database updates.
 */
final readonly class ConsoleCommandRunner
{
    public function __construct(
        private KernelInterface $kernel,
    ) {}

    /**
     * Runs non-interactively with the verbosity of the given output.
     *
     * The console reads SHELL_VERBOSITY from $_ENV before $_SERVER and getenv(), and a
     * quiet value left there by an earlier command would hide the output. Application::run()
     * restores $_SERVER and the process environment itself; $_ENV is restored here.
     */
    public function run(InputInterface $input, OutputInterface $output): int
    {
        $application = new Application($this->kernel);
        $application->setAutoExit(false);
        $input->setInteractive(false);

        $previousShellVerbosity = $_ENV['SHELL_VERBOSITY'] ?? null;
        $_ENV['SHELL_VERBOSITY'] = '0';

        try {
            return $application->run($input, $output);
        } finally {
            if ($previousShellVerbosity === null) {
                unset($_ENV['SHELL_VERBOSITY']);
            } else {
                $_ENV['SHELL_VERBOSITY'] = $previousShellVerbosity;
            }
        }
    }
}
