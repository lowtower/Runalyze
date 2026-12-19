<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

final readonly class SystemHealthProvider
{
    public function __construct(
        private Connection $connection,
        #[Autowire(param: 'RUNALYZE_VERSION')]
        private string $version,
        #[Autowire(param: 'app.user_can_register')]
        private bool $registrationEnabled,
    ) {}

    /**
     * @return array{version: string, registrationEnabled: bool, databaseAvailable: bool, failedJobs: ?int}
     */
    public function getStatus(): array
    {
        $databaseAvailable = $this->isDatabaseAvailable();

        return [
            'version' => $this->version,
            'registrationEnabled' => $this->registrationEnabled,
            'databaseAvailable' => $databaseAvailable,
            'failedJobs' => $databaseAvailable ? $this->readFailedJobs() : null,
        ];
    }

    private function isDatabaseAvailable(): bool
    {
        try {
            $this->connection->fetchOne('SELECT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function readFailedJobs(): ?int
    {
        try {
            $count = $this->connection->fetchOne(
                'SELECT COUNT(*) FROM messenger_messages WHERE queue_name = :queue',
                [
                    'queue' => 'failed',
                ]
            );

            return is_numeric($count) ? (int) $count : null;
        } catch (Throwable) {
            return null;
        }
    }
}
