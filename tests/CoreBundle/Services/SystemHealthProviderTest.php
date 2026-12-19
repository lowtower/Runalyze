<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Services\SystemHealthProvider;
use RuntimeException;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class SystemHealthProviderTest extends TestCase
{
    public function testStatusContainsOnlyOperationalSummaryValues(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->exactly(2))
            ->method('fetchOne')
            ->willReturnCallback(static fn (string $query): int|string => str_contains($query, 'COUNT(*)') ? '3' : 1);
        $provider = new SystemHealthProvider($connection, '5.0.0', true);

        $this->assertSame([
            'version' => '5.0.0',
            'registrationEnabled' => true,
            'databaseAvailable' => true,
            'failedJobs' => 3,
        ], $provider->getStatus());
    }

    public function testDatabaseFailureIsReportedWithoutErrorDetails(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willThrowException(new RuntimeException('secret database details'));
        $provider = new SystemHealthProvider($connection, '5.0.0', false);

        $this->assertSame([
            'version' => '5.0.0',
            'registrationEnabled' => false,
            'databaseAvailable' => false,
            'failedJobs' => null,
        ], $provider->getStatus());
    }

    public function testNonNumericFailedJobCountIsReportedAsUnavailable(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willReturnCallback(
            static fn (string $query): string => str_contains($query, 'COUNT(*)') ? 'unknown' : '1'
        );
        $provider = new SystemHealthProvider($connection, '5.0.0', true);

        $this->assertNull($provider->getStatus()['failedJobs']);
    }

    public function testMissingFailedTransportIsReportedAsUnavailable(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willReturnCallback(
            static function (string $query): int {
                if (str_contains($query, 'COUNT(*)')) {
                    throw new RuntimeException('missing table');
                }

                return 1;
            }
        );
        $provider = new SystemHealthProvider($connection, '5.0.0', true);

        $this->assertTrue($provider->getStatus()['databaseAvailable']);
        $this->assertNull($provider->getStatus()['failedJobs']);
    }
}
