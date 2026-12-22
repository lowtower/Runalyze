<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Services\SystemHealthProvider;
use RuntimeException;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class SystemHealthProviderTest extends TestCase
{
    public function testStatusContainsOnlyOperationalSummaryValues(): void
    {
        $provider = new SystemHealthProvider($this->availableDatabase(), $this->failedTransport(3), '5.0.0', true);

        $this->assertSame([
            'version' => '5.0.0',
            'registrationEnabled' => true,
            'databaseAvailable' => true,
            'failedJobs' => 3,
        ], $provider->getStatus());
    }

    public function testDatabaseFailureIsReportedWithoutErrorDetails(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willThrowException(new RuntimeException('secret database details'));
        $failedTransport = $this->createMock(CountableTransport::class);
        $failedTransport->expects($this->never())->method('getMessageCount');
        $provider = new SystemHealthProvider($connection, $failedTransport, '5.0.0', false);

        $this->assertSame([
            'version' => '5.0.0',
            'registrationEnabled' => false,
            'databaseAvailable' => false,
            'failedJobs' => null,
        ], $provider->getStatus());
    }

    public function testFailedTransportWithoutMessageCountIsReportedAsUnavailable(): void
    {
        $provider = new SystemHealthProvider($this->availableDatabase(), new InMemoryTransport(), '5.0.0', true);

        $this->assertTrue($provider->getStatus()['databaseAvailable']);
        $this->assertNull($provider->getStatus()['failedJobs']);
    }

    public function testUnreadableFailedTransportIsReportedAsUnavailable(): void
    {
        $failedTransport = $this->createStub(CountableTransport::class);
        $failedTransport->method('getMessageCount')->willThrowException(new RuntimeException('missing table'));
        $provider = new SystemHealthProvider($this->availableDatabase(), $failedTransport, '5.0.0', true);

        $this->assertTrue($provider->getStatus()['databaseAvailable']);
        $this->assertNull($provider->getStatus()['failedJobs']);
    }

    private function availableDatabase(): Connection
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willReturn(1);

        return $connection;
    }

    private function failedTransport(int $count): CountableTransport
    {
        $failedTransport = $this->createStub(CountableTransport::class);
        $failedTransport->method('getMessageCount')->willReturn($count);

        return $failedTransport;
    }
}

interface CountableTransport extends TransportInterface, MessageCountAwareInterface {}
