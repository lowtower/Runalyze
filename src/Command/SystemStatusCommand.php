<?php

declare(strict_types=1);

namespace App\Command;

use App\Services\SystemHealthProvider;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class SystemStatusCommand
{
    public function __construct(
        private SystemHealthProvider $health,
        #[Autowire(param: 'kernel.environment')]
        private string $environment,
    ) {}

    #[AsCommand(name: 'runalyze:system:status', description: 'Check the running installation without changing it.')]
    public function __invoke(
        OutputInterface $output,
        #[Option(description: 'Output format (text or json)')]
        string $format = 'text',
    ): int {
        if (! in_array($format, ['text', 'json'], true)) {
            $output->writeln('<error>Use --format=text or --format=json.</error>');

            return Command::INVALID;
        }

        $status = $this->health->getStatus() + [
            'environment' => $this->environment,
            'phpVersion' => PHP_VERSION,
        ];

        if ($format === 'json') {
            $output->writeln(json_encode($status, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);
        } else {
            $output->writeln([
                'RUNALYZE: ' . $status['version'],
                'Environment: ' . $status['environment'],
                'PHP: ' . $status['phpVersion'],
                'Database: ' . ($status['databaseAvailable'] ? 'available' : 'unavailable'),
                'Pending migrations: ' . ($status['pendingMigrations'] ?? 'unavailable'),
                'Failed jobs: ' . ($status['failedJobs'] ?? 'unavailable'),
                'Unwritable directories: ' . ($status['unwritableDirectories'] === [] ? 'none' : implode(', ', $status['unwritableDirectories'])),
                'Timezone index: ' . ($status['timezoneIndexAvailable'] ? 'available' : 'missing or outdated, run php bin/download-data.php timezone'),
                'Place index: ' . ($status['placeIndexAvailable'] ? 'available' : 'missing, run php bin/download-data.php places'),
                'Public registration: ' . ($status['registrationEnabled'] ? 'enabled' : 'disabled'),
                'Host names: ' . ($status['hostNamesRestricted'] ? 'restricted' : 'unrestricted'),
            ], OutputInterface::OUTPUT_RAW);
        }

        return $status['databaseAvailable'] && $status['pendingMigrations'] === 0
            && $status['failedJobs'] === 0 && $status['unwritableDirectories'] === [] && $status['timezoneIndexAvailable']
            ? Command::SUCCESS
            : Command::FAILURE;
    }
}
