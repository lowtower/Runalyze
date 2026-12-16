<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\DatabaseCleanup;

use Doctrine\DBAL\Connection;
use Runalyze\Bundle\CoreBundle\Component\Dataset\LegacyMetadataCache;
use Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup\EquipmentStatisticsUpdater;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class EquipmentStatisticsUpdaterTest extends KernelTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->connection) && $this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        } finally {
            parent::tearDown();
        }
    }

    public function testRecalculatesOnlyEquipmentAndActivitiesOfRequestedAccount(): void
    {
        $accountId = $this->insert('account', [
            'username' => 'equipment-statistics-owner',
            'mail' => 'equipment-statistics-owner@example.test',
        ]);
        $otherAccountId = $this->insert('account', [
            'username' => 'equipment-statistics-other',
            'mail' => 'equipment-statistics-other@example.test',
        ]);
        $typeId = $this->insert('equipment_type', [
            'name' => 'Test',
            'accountid' => $accountId,
        ]);
        $otherTypeId = $this->insert('equipment_type', [
            'name' => 'Other',
            'accountid' => $otherAccountId,
        ]);
        $sportId = $this->insert('sport', [
            'name' => 'Test',
            'accountid' => $accountId,
        ]);
        $otherSportId = $this->insert('sport', [
            'name' => 'Other',
            'accountid' => $otherAccountId,
        ]);
        $equipmentIds = [];

        foreach (['Test A', 'Test B', 'Test C'] as $name) {
            $equipmentIds[] = $this->insert('equipment', [
                'name' => $name,
                'typeid' => $typeId,
                'notes' => '',
                'distance' => 10,
                'time' => 100,
                'accountid' => $accountId,
            ]);
        }

        $otherEquipmentId = $this->insert('equipment', [
            'name' => 'Other equipment',
            'typeid' => $otherTypeId,
            'notes' => '',
            'distance' => 42,
            'time' => 123,
            'accountid' => $otherAccountId,
        ]);
        $firstActivity = $this->insert('training', [
            'distance' => 10,
            's' => 3600,
            'accountid' => $accountId,
            'sportid' => $sportId,
            'time' => 1477843525,
        ]);
        $secondActivity = $this->insert('training', [
            'distance' => 20,
            's' => 7200,
            'accountid' => $accountId,
            'sportid' => $sportId,
            'time' => 1477843525,
        ]);
        $otherActivity = $this->insert('training', [
            'distance' => 99,
            's' => 9000,
            'accountid' => $otherAccountId,
            'sportid' => $otherSportId,
            'time' => 1477843525,
        ]);

        foreach ([
            [$firstActivity, $equipmentIds[0]],
            [$firstActivity, $equipmentIds[1]],
            [$secondActivity, $equipmentIds[1]],
            [$otherActivity, $equipmentIds[1]],
            [$firstActivity, $otherEquipmentId],
        ] as [$activityId, $equipmentId]) {
            $this->connection->insert('runalyze_activity_equipment', [
                'activityid' => $activityId,
                'equipmentid' => $equipmentId,
            ]);
        }

        $cache = new LegacyMetadataCache();
        $updater = new EquipmentStatisticsUpdater($this->connection, 'runalyze_', $cache);
        $ownerEquipment = [
            $equipmentIds[0] => [
                'distance' => 10,
                'time' => 100,
            ],
        ];
        $otherEquipment = [
            $otherEquipmentId => [
                'distance' => 42,
                'time' => 123,
            ],
        ];
        $ownerSports = [
            $sportId => [
                'name' => 'Test',
            ],
        ];
        $otherSports = [
            $otherSportId => [
                'name' => 'Other',
            ],
        ];
        $cache->store('equipment', $accountId, '', $ownerEquipment);
        $cache->store('equipment', $otherAccountId, '', $otherEquipment);
        $cache->store('sport', $accountId, '', $ownerSports);
        $cache->store('sport', $otherAccountId, '', $otherSports);

        $this->assertSame(3, $updater->recalculate($accountId));
        $this->assertNull($cache->rows('equipment', $accountId));
        $this->assertSame($otherEquipment, $cache->rows('equipment', $otherAccountId));
        $this->assertSame($ownerSports, $cache->rows('sport', $accountId));
        $this->assertSame($otherSports, $cache->rows('sport', $otherAccountId));
        $this->assertEquals([10, 3600], $this->statisticsFor($equipmentIds[0]));
        $this->assertEquals([30, 10800], $this->statisticsFor($equipmentIds[1]));
        $this->assertEquals([0, 0], $this->statisticsFor($equipmentIds[2]));
        $this->assertEquals([42, 123], $this->statisticsFor($otherEquipmentId));
    }

    /**
     * @param array<string, mixed> $values
     */
    private function insert(string $table, array $values): int
    {
        $this->connection->insert('runalyze_' . $table, $values);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @return list<mixed>
     */
    private function statisticsFor(int $equipmentId): array
    {
        $row = $this->connection->fetchNumeric('SELECT distance, time FROM runalyze_equipment WHERE id = ?', [$equipmentId]);
        $this->assertIsArray($row);

        return $row;
    }
}
