<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\DatabaseCleanup;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ConnectionException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup\EquipmentStatisticsUpdater;
use Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup\JobGeneral;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\UserRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationUpdater;
use Runalyze\Bundle\CoreBundle\Services\HeartRateStatisticsUpdater;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\RecalculationManager;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class JobGeneralTest extends TestCase
{
    public function testEquipmentStatisticsAreRecalculatedForTheAccount(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->once())
            ->method('executeStatement')
            ->with($this->stringContains('equipment'), [42, 42])
            ->willReturn(3);

        $this->assertSame(
            ['Statistics have been recalculated for all <strong>3</strong> pieces of equipment.'],
            $this->messagesOfEquipmentJob($connection)
        );
    }

    public function testFailedRecalculationOfEquipmentStatisticsIsReported(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('executeStatement')
            ->willThrowException(new ConnectionException());

        $this->assertSame(
            ['There was a problem while recalculating your equipment statistics'],
            $this->messagesOfEquipmentJob($connection)
        );
    }

    public function testAccountMustBeStored(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->jobFor(new Account(0), $this->createStub(Connection::class));
    }

    /**
     * @return array<string>
     */
    private function messagesOfEquipmentJob(Connection $connection): array
    {
        $account = $this->createStub(Account::class);
        $account->method('getId')->willReturn(42);

        $job = $this->jobFor($account, $connection);
        $job->run();

        return $job->messages();
    }

    private function jobFor(Account $account, Connection $connection): JobGeneral
    {
        return new JobGeneral(
            [
                JobGeneral::EQUIPMENT => true,
            ],
            $account,
            new FakeTranslator(),
            $this->createStub(RecalculationManager::class),
            $this->createStub(ConfigurationManager::class),
            new EquipmentStatisticsUpdater($connection, 'runalyze_'),
            new HeartRateStatisticsUpdater($this->createStub(UserRepository::class), $this->createStub(ConfigurationUpdater::class)),
            $this->createStub(LegacyCache::class)
        );
    }
}
