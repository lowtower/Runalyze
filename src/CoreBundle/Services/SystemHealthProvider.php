<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Throwable;

final readonly class SystemHealthProvider
{
    public function __construct(
        private Connection $connection,
        #[Autowire(service: 'messenger.transport.failed')]
        private TransportInterface $failedTransport,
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

    /**
     * Asks the configured failure transport, so its DSN, table and queue name stay in messenger.php.
     */
    private function readFailedJobs(): ?int
    {
        if (! $this->failedTransport instanceof MessageCountAwareInterface) {
            return null;
        }

        try {
            return $this->failedTransport->getMessageCount();
        } catch (Throwable) {
            return null;
        }
    }
}
