<?php

declare(strict_types=1);

namespace App\Console;

use App\Component\Installation\InstallationReport;
use App\Component\Installation\InstallationRequirements;
use Symfony\Component\Console\Output\OutputInterface;

final class InstallationOutput
{
    public static function writeRequirements(OutputInterface $output, InstallationReport $report): void
    {
        $output->writeln('<info>Check requirements...</info>');
        $phpStatus = match (true) {
            ! $report->supportedPhp => '<error>error</error>',
            ! $report->recommendedPhp => '<comment>warning</comment>',
            default => '<info>info</info>',
        };
        $output->writeln('  * Check PHP version ... ' . $phpStatus);
        if (! $report->supportedPhp || ! $report->recommendedPhp) {
            $output->writeln(sprintf(
                '    RUNALYZE requires PHP %s. Use %s or later on this branch.',
                InstallationRequirements::REQUIRED_PHP_BRANCH,
                InstallationRequirements::RECOMMENDED_PHP_VERSION,
            ));
        }

        if ($report->unusedPrefix !== null) {
            $output->writeln('  * Check that database prefix is not used ... ' . ($report->unusedPrefix ? '<info>info</info>' : '<error>error</error>'));
            if (! $report->unusedPrefix) {
                $output->writeln('    A table or view uses this prefix. Maybe RUNALYZE is already installed.');
            }
        }

        $writable = $report->unwritableDirectories === [];
        $output->writeln('  * Check that directories for cache, log and import are writable ... ' . ($writable ? '<info>info</info>' : '<error>error</error>'));
        if (! $writable) {
            $output->writeln('    Missing or unwritable directories: ' . implode(', ', $report->unwritableDirectories));
        }

        $output->writeln(match (true) {
            ! $report->canInstall() => '<error>Not all requirements are fulfilled, installation not possible.</error>',
            ! $report->recommendedPhp => '<comment>There were some warnings, installation may still be possible.</comment>',
            default => '<info>All requirements are fulfilled.</info>',
        });
    }
}
