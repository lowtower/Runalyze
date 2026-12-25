<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\Backup;

use App\Tests\Fixture\MariaDbAccountFixture;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonBackup;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonBackupAnalyzer;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonImporter;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use Runalyze\Configuration\Category\General;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Translation\TranslatorInterface;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class JsonImporterTest extends KernelTestCase
{
    protected string $Base;

    protected Connection $DB;

    protected int $AccountID;

    protected string $Prefix = 'runalyze_';

    private LegacyCache $legacyCache;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Base = __DIR__ . '/../../../../testfiles/backup/';
        $connection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $connection);
        $this->DB = $connection;
        $this->DB->beginTransaction();
        MariaDbAccountFixture::replaceLegacyAccounts($connection);

        $this->AccountID = 1;
        $this->legacyCache = $this->createStub(LegacyCache::class);
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->DB) && $this->DB->isTransactionActive()) {
                $this->DB->rollBack();
            }
        } finally {
            parent::tearDown();
        }
    }

    private function fillDummyTrainings(): int
    {
        $this->DB->executeStatement('INSERT INTO `runalyze_training` (`sportid`, `time`, `distance`, `accountid`, `s`) VALUES (?, ?, ?, ?, ?)', [1, time() - 86400, 15, $this->AccountID, 2]);
        $this->DB->executeStatement('INSERT INTO `runalyze_training` (`sportid`, `time`, `distance`, `accountid`, `s`) VALUES (?, ?, ?, ?, ?)', [1, time(), 10, $this->AccountID, 2]);

        return 2;
    }

    private function fillDummyUser(): int
    {
        $this->DB->executeStatement('INSERT INTO `runalyze_user` (`time`, `weight`, `accountid`) VALUES (?, ?, ?)', [time() - 86400, 72, $this->AccountID]);
        $this->DB->executeStatement('INSERT INTO `runalyze_user` (`time`, `weight`, `accountid`) VALUES (?, ?, ?)', [time(), 70, $this->AccountID]);

        return 2;
    }

    /**
     * Test deletes
     */
    public function testDeleteActivities(): void
    {
        $this->fillDummyTrainings();
        $numUser = $this->fillDummyUser();

        $Importer = new JsonImporter($this->Base . 'default-empty.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator(), $this->legacyCache);
        $Importer->deleteOldActivities();

        $this->assertEquals(0, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID)->fetchOne());
        $this->assertEquals($numUser, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_user` WHERE `accountid`=' . $this->AccountID)->fetchOne());
    }

    public function testImportResultsUseExplicitTranslator(): void
    {
        $this->fillDummyTrainings();
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')
            ->willReturnCallback(static fn (string $id): string => 'translated-' . $id);
        $importer = new JsonImporter($this->Base . 'default-empty.json.gz', $this->DB, $this->AccountID, $this->Prefix, $translator, $this->legacyCache);
        $importer->deleteOldActivities();

        $this->assertStringContainsString('<strong>translated-Activities</strong>: 2 deleted, 0 updated, 0 inserted', $importer->resultsAsString());
    }

    public function testDeleteBody(): void
    {
        $numTrainings = $this->fillDummyTrainings();
        $this->fillDummyUser();

        $Importer = new JsonImporter($this->Base . 'default-empty.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator(), $this->legacyCache);
        $Importer->deleteOldBodyValues();

        $this->assertEquals($numTrainings, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID)->fetchOne());
        $this->assertEquals(0, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_user` WHERE `accountid`=' . $this->AccountID)->fetchOne());
    }

    public function testFailedImportRollsBackDeletesUpdatesAndInsertsInsideCallerTransaction(): void
    {
        $this->fillDummyTrainings();
        $this->fillDummyUser();
        $this->DB->executeStatement('INSERT INTO runalyze_conf (`category`, `key`, `value`, accountid) VALUES (?, ?, ?, ?)', ['test-data', 'ATOMIC_IMPORT', 'before', $this->AccountID]);

        $trainingIds = $this->DB->fetchFirstColumn('SELECT id FROM runalyze_training WHERE accountid = ? ORDER BY id', [$this->AccountID]);
        $bodyValues = $this->DB->fetchAllAssociative('SELECT * FROM runalyze_user WHERE accountid = ? ORDER BY id', [$this->AccountID]);
        $selectConfig = 'SELECT `value` FROM runalyze_conf WHERE accountid = ? AND `key` = ?';
        $selectSport = 'SELECT id FROM runalyze_sport WHERE accountid = ? AND name = ?';
        $filename = tempnam(sys_get_temp_dir(), 'runalyze-import-');
        $this->assertNotFalse($filename);

        $lines = [
            'version=test',
            '',
            '{"TABLE":"runalyze_conf"}',
            '{"1":{"key":"ATOMIC_IMPORT","value":"after"}}',
            '',
            '{"TABLE":"runalyze_sport"}',
            '{"1":{"name":"Atomic backup sport"}}',
        ];

        try {
            $this->writeImportArchive($filename, [...$lines, '{"2":{"name":"Invalid backup sport","img":"unknown.gif"}}', '']);
            $cache = $this->createMock(LegacyCache::class);
            $cache->expects($this->never())->method('clearAccount');
            $importer = new JsonImporter($filename, $this->DB, $this->AccountID, $this->Prefix, new FakeTranslator(), $cache);
            $importer->enableOverwritingConfig();

            try {
                $importer->importData(deleteActivities: true, deleteBodyValues: true);
                $this->fail('The incomplete backup must not be imported.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('Backup row does not match the prepared columns.', $exception->getMessage());
            }

            $this->assertSame(1, $this->DB->getTransactionNestingLevel());
            $this->assertSame($trainingIds, $this->DB->fetchFirstColumn('SELECT id FROM runalyze_training WHERE accountid = ? ORDER BY id', [$this->AccountID]));
            $this->assertSame($bodyValues, $this->DB->fetchAllAssociative('SELECT * FROM runalyze_user WHERE accountid = ? ORDER BY id', [$this->AccountID]));
            $this->assertSame('before', $this->DB->fetchOne($selectConfig, [$this->AccountID, 'ATOMIC_IMPORT']));
            $this->assertFalse($this->DB->fetchOne($selectSport, [$this->AccountID, 'Atomic backup sport']));
            $this->assertSame('Nothing changed.', $importer->resultsAsString());

            unset($importer);
            $this->writeImportArchive($filename, [...$lines, '']);

            $retryCache = $this->createMock(LegacyCache::class);
            $retryCache->expects($this->once())->method('clearAccount')->with($this->AccountID);
            $retry = new JsonImporter($filename, $this->DB, $this->AccountID, $this->Prefix, new FakeTranslator(), $retryCache);
            $retry->enableOverwritingConfig();
            $retry->importData(deleteActivities: true, deleteBodyValues: true);

            $this->assertSame(1, $this->DB->getTransactionNestingLevel());
            $this->assertSame([], $this->DB->fetchFirstColumn('SELECT id FROM runalyze_training WHERE accountid = ?', [$this->AccountID]));
            $this->assertSame([], $this->DB->fetchAllAssociative('SELECT * FROM runalyze_user WHERE accountid = ?', [$this->AccountID]));
            $this->assertSame('after', $this->DB->fetchOne($selectConfig, [$this->AccountID, 'ATOMIC_IMPORT']));
            $this->assertNotFalse($this->DB->fetchOne($selectSport, [$this->AccountID, 'Atomic backup sport']));
        } finally {
            unlink($filename);
        }
    }

    public function testSuccessfulImportInvalidatesOnlyTheTargetAccountCache(): void
    {
        $path = sys_get_temp_dir() . '/import_cache_test_' . uniqid('', true);
        $filesystem = new Filesystem();
        $filesystem->mkdir($path);

        try {
            $cache = new LegacyCache(new FilesystemAdapter('legacy', 0, $path));
            $cache->set('training42', 'target', 3600, $this->AccountID);
            $cache->set('training42', 'other', 3600, 2);
            $cache->set('training42', 'account-zero', 3600, 0);
            $cache->set('training42', 'shared', 3600);

            $importer = new JsonImporter($this->Base . 'default-empty.json.gz', $this->DB, $this->AccountID, $this->Prefix, new FakeTranslator(), $cache);
            $importer->importData();

            $this->assertNull($cache->get('training42', $this->AccountID));
            $this->assertSame('other', $cache->get('training42', 2));
            $this->assertSame('account-zero', $cache->get('training42', 0));
            $this->assertSame('shared', $cache->get('training42'));
        } finally {
            $filesystem->remove($path);
        }
    }

    public function testFailedImportWithoutCallerTransactionRollsBackInsertedRows(): void
    {
        $this->DB->rollBack();

        $accountId = $this->insertRoundTripEntity('account', [
            'username' => 'backup-rollback-without-caller',
            'mail' => 'backup-rollback-without-caller@example.test',
        ]);
        $filename = false;

        try {
            $filename = tempnam(sys_get_temp_dir(), 'runalyze-import-');
            $this->assertNotFalse($filename);
            $this->assertFalse($this->DB->isTransactionActive());
            $this->writeImportArchive($filename, [
                'version=test',
                '',
                '{"TABLE":"runalyze_sport"}',
                '{"1":{"name":"Rollback-only backup sport"}}',
                '{"2":{"name":"Invalid backup sport","img":"unknown.gif"}}',
                '',
            ]);

            $importer = new JsonImporter($filename, $this->DB, $accountId, $this->Prefix, new FakeTranslator(), $this->legacyCache);
            try {
                $importer->importData();
                $this->fail('The incomplete backup must not be imported.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('Backup row does not match the prepared columns.', $exception->getMessage());
            }

            $this->assertFalse($this->DB->isTransactionActive());
            $this->assertFalse($this->DB->fetchOne('SELECT id FROM runalyze_sport WHERE accountid = ? AND name = ?', [$accountId, 'Rollback-only backup sport']));
            $this->assertSame('Nothing changed.', $importer->resultsAsString());
        } finally {
            try {
                while ($this->DB->isTransactionActive()) {
                    $this->DB->rollBack();
                }

                $this->DB->delete('runalyze_account', [
                    'id' => $accountId,
                ]);
            } finally {
                if ($filename !== false) {
                    unlink($filename);
                }
            }
        }
    }

    /**
     * @param list<string> $lines
     */
    private function writeImportArchive(string $filename, array $lines): void
    {
        $backup = gzencode(implode("\n", $lines));
        $this->assertNotFalse($backup);
        $this->assertNotFalse(file_put_contents($filename, $backup));
    }

    #[TestWith(['runalyze_type', '{"name":"Type without sport","sportid":null}', 'Backup row contains an invalid reference.'])]
    #[TestWith(['runalyze_type', '{"name":"Type with a wrong sport","sportid":"abc"}', 'Backup row contains an invalid reference.'])]
    #[TestWith(['runalyze_equipment_sport', '{"sportid":1.5,"equipment_typeid":1}', 'Backup row contains an invalid reference.'])]
    #[TestWith(['runalyze_equipment_to_sport', '{"sportid":1}', 'Backup row contains an invalid reference.'])]
    #[TestWith(['runalyze_conf', '{"key":"MAINSPORT"}', 'Backup row does not contain all required columns.'])]
    #[TestWith(['runalyze_dataset', '{"keyid":1}', 'Backup row does not contain all required columns.'])]
    public function testRejectsDamagedRows(string $table, string $row, string $expectedMessage): void
    {
        $filename = tempnam(sys_get_temp_dir(), 'runalyze-import-');
        $this->assertNotFalse($filename);
        $this->writeImportArchive($filename, ['{"TABLE":"' . $table . '"}', '{"1":' . $row . '}', '']);

        $importer = new JsonImporter($filename, $this->DB, $this->AccountID, $this->Prefix, new FakeTranslator(), $this->legacyCache);
        $importer->enableOverwritingConfig();
        $importer->enableOverwritingDataset();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains($expectedMessage);

        try {
            $importer->importData();
        } finally {
            unlink($filename);
        }
    }

    public function testExistingEntriesAreFoundByNameInAnyColumnOrder(): void
    {
        $sportId = $this->insertRoundTripEntity('sport', [
            'accountid' => $this->AccountID,
            'name' => 'Existing sport',
        ]);
        $filename = tempnam(sys_get_temp_dir(), 'runalyze-import-');
        $this->assertNotFalse($filename);

        try {
            $this->writeImportArchive($filename, ['{"TABLE":"runalyze_sport"}', '{"1":{"img":"unknown.gif","name":"Existing sport"}}', '']);
            new JsonImporter($filename, $this->DB, $this->AccountID, $this->Prefix, new FakeTranslator(), $this->legacyCache)->importData();

            $this->assertEquals([$sportId], $this->DB->fetchFirstColumn('SELECT id FROM runalyze_sport WHERE accountid = ? AND name = ?', [$this->AccountID, 'Existing sport']));
        } finally {
            unlink($filename);
        }
    }

    public function testImportUsesColumnNamesWhenRowOrderDiffers(): void
    {
        $filename = tempnam(sys_get_temp_dir(), 'runalyze-import-');
        $this->assertNotFalse($filename);

        try {
            $this->writeImportArchive($filename, [
                'version=test',
                '',
                '{"TABLE":"runalyze_sport"}',
                '{"1":{"name":"Ordered sport","img":"running.gif"}}',
                '{"2":{"img":"cycling.gif","name":"Reordered sport"}}',
                '',
            ]);

            $importer = new JsonImporter($filename, $this->DB, $this->AccountID, $this->Prefix, new FakeTranslator(), $this->legacyCache);
            $importer->importData();

            $this->assertSame([
                [
                    'name' => 'Ordered sport',
                    'img' => 'running.gif',
                ],
                [
                    'name' => 'Reordered sport',
                    'img' => 'cycling.gif',
                ],
            ], $this->DB->fetchAllAssociative('SELECT name, img FROM runalyze_sport WHERE accountid = ? AND name IN (?, ?) ORDER BY name', [$this->AccountID, 'Ordered sport', 'Reordered sport']));
        } finally {
            unlink($filename);
        }
    }

    #[TestWith(['training', 'route', 'RouteId'])]
    #[TestWith(['sport', 'equipment_type', 'Main_EquipmentTypeId'])]
    public function testRejectsForeignReferencesInDifferentlyCasedColumns(string $table, string $foreignTable, string $column): void
    {
        $foreignAccountId = $this->insertRoundTripEntity('account', [
            'username' => 'backup-foreign-columns',
            'mail' => 'backup-foreign-columns@example.test',
        ]);
        $foreignId = $this->insertRoundTripEntity($foreignTable, [
            'accountid' => $foreignAccountId,
            'name' => 'Foreign entity',
        ]);
        $values = $table === 'training' ? '"time":1700000000,"s":60,"sportid":1' : '"name":"Forged sport"';
        $filename = tempnam(sys_get_temp_dir(), 'runalyze-import-');
        $this->assertNotFalse($filename);

        try {
            $this->writeImportArchive($filename, [
                'version=test',
                '',
                '{"TABLE":"runalyze_sport"}',
                '{"1":{"name":"Backup sport"}}',
                '',
                '{"TABLE":"runalyze_' . $table . '"}',
                sprintf('{"1":{%s,"%s":%d}}', $values, $column, $foreignId),
                '',
            ]);
            $importer = new JsonImporter($filename, $this->DB, $this->AccountID, $this->Prefix, new FakeTranslator(), $this->legacyCache);

            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessageIsOrContains('Backup row contains unknown columns.');
            $importer->importData();
        } finally {
            unlink($filename);
        }
    }

    public function testPreservesExistingSportReferencesAndRejectsUnresolvedOrMismatchedReferences(): void
    {
        $existingSportId = $this->insertRoundTripEntity('sport', [
            'accountid' => $this->AccountID,
            'name' => 'Existing reference sport',
        ]);
        $existingTypeId = $this->insertRoundTripEntity('type', [
            'accountid' => $this->AccountID,
            'sportid' => $existingSportId,
            'name' => 'Existing reference type',
        ]);
        $existingEquipmentTypeId = $this->insertRoundTripEntity('equipment_type', [
            'accountid' => $this->AccountID,
            'name' => 'Existing reference equipment type',
        ]);
        $this->DB->update('runalyze_sport', [
            'default_typeid' => $existingTypeId,
            'main_equipmenttypeid' => $existingEquipmentTypeId,
        ], [
            'id' => $existingSportId,
        ]);

        $foreignAccountId = $this->insertRoundTripEntity('account', [
            'username' => 'backup-foreign-references',
            'mail' => 'backup-foreign-references@example.test',
        ]);
        $foreignEquipmentTypeId = $this->insertRoundTripEntity('equipment_type', [
            'accountid' => $foreignAccountId,
            'name' => 'Foreign reference equipment type',
        ]);

        $filename = tempnam(sys_get_temp_dir(), 'runalyze-import-');
        $this->assertNotFalse($filename);

        try {
            $this->writeImportArchive($filename, [
                'version=test',
                '',
                '{"TABLE":"runalyze_sport"}',
                '{"1":{"name":"Existing reference sport","default_typeid":null,"main_equipmenttypeid":null}}',
                sprintf('{"2":{"name":"New reference sport","default_typeid":3,"main_equipmenttypeid":%d}}', $foreignEquipmentTypeId),
                '',
                '{"TABLE":"runalyze_type"}',
                '{"3":{"name":"Existing reference type","sportid":1}}',
                '',
            ]);

            $importer = new JsonImporter($filename, $this->DB, $this->AccountID, $this->Prefix, new FakeTranslator(), $this->legacyCache);
            $importer->importData();

            $this->assertEquals([
                'default_typeid' => $existingTypeId,
                'main_equipmenttypeid' => $existingEquipmentTypeId,
            ], $this->DB->fetchAssociative('SELECT default_typeid, main_equipmenttypeid FROM runalyze_sport WHERE id = ?', [$existingSportId]));
            $this->assertSame([
                'default_typeid' => null,
                'main_equipmenttypeid' => null,
            ], $this->DB->fetchAssociative('SELECT default_typeid, main_equipmenttypeid FROM runalyze_sport WHERE accountid = ? AND name = ?', [$this->AccountID, 'New reference sport']));
        } finally {
            unlink($filename);
        }
    }

    public function testRestoresExportedActivityGraphIntoAnotherAccount(): void
    {
        $sourceAccountId = $this->insertRoundTripEntity('account', [
            'username' => 'backup-roundtrip-source',
            'mail' => 'backup-roundtrip-source@example.test',
        ]);
        $targetAccountId = $this->insertRoundTripEntity('account', [
            'username' => 'backup-roundtrip-target',
            'mail' => 'backup-roundtrip-target@example.test',
        ]);
        $sportId = $this->insertRoundTripEntity('sport', [
            'accountid' => $sourceAccountId,
            'name' => 'Roundtrip sport',
        ]);
        $typeId = $this->insertRoundTripEntity('type', [
            'accountid' => $sourceAccountId,
            'sportid' => $sportId,
            'name' => 'Roundtrip type',
        ]);
        $routeId = $this->insertRoundTripEntity('route', [
            'accountid' => $sourceAccountId,
            'name' => 'Roundtrip route',
            'distance' => '12.34',
        ]);
        $equipmentTypeId = $this->insertRoundTripEntity('equipment_type', [
            'accountid' => $sourceAccountId,
            'name' => 'Roundtrip equipment type',
        ]);
        $this->DB->update('runalyze_sport', [
            'default_typeid' => $typeId,
            'main_equipmenttypeid' => $equipmentTypeId,
        ], [
            'id' => $sportId,
        ]);

        $equipmentId = $this->insertRoundTripEntity('equipment', [
            'accountid' => $sourceAccountId,
            'typeid' => $equipmentTypeId,
            'name' => 'Roundtrip equipment',
            'notes' => 'Equipment notes',
        ]);
        $tagId = $this->insertRoundTripEntity('tag', [
            'accountid' => $sourceAccountId,
            'tag' => 'Roundtrip tag',
        ]);
        $activityId = $this->insertRoundTripEntity('training', [
            'accountid' => $sourceAccountId,
            'sportid' => $sportId,
            'typeid' => $typeId,
            'routeid' => $routeId,
            'time' => 1477839906,
            'distance' => '12.34',
            's' => '3600.50',
            'title' => 'Roundtrip activity',
            'notes' => "First line\nSecond line",
        ]);
        $userId = $this->insertRoundTripEntity('user', [
            'accountid' => $sourceAccountId,
            'time' => 1477839906,
            'weight' => '72.50',
            'pulse_rest' => 45,
        ]);

        foreach ([
            'trackdata' => [
                'time' => '0|60|120',
                'distance' => '0|0.1|0.2',
            ],
            'hrv' => [
                'data' => '800|810|790',
            ],
            'swimdata' => [
                'stroke' => '10|11',
                'pool_length' => 25,
            ],
        ] as $table => $values) {
            $this->DB->insert('runalyze_' . $table, [
                'accountid' => $sourceAccountId,
                'activityid' => $activityId,
                ...$values,
            ]);
        }

        $this->DB->insert('runalyze_raceresult', [
            'accountid' => $sourceAccountId,
            'activity_id' => $activityId,
            'official_time' => '3601.00',
            'official_distance' => '12.34',
            'name' => 'Roundtrip race',
        ]);
        $this->DB->insert('runalyze_equipment_sport', [
            'sportid' => $sportId,
            'equipment_typeid' => $equipmentTypeId,
        ]);
        $this->DB->insert('runalyze_equipment_to_sport', [
            'sportid' => $sportId,
            'equipment_id' => $equipmentId,
        ]);
        $this->DB->insert('runalyze_activity_equipment', [
            'activityid' => $activityId,
            'equipmentid' => $equipmentId,
        ]);
        $this->DB->insert('runalyze_activity_tag', [
            'activityid' => $activityId,
            'tagid' => $tagId,
        ]);

        $directory = sys_get_temp_dir() . '/runalyze-roundtrip-' . bin2hex(random_bytes(8));
        new Filesystem()->mkdir($directory, 0700);
        $filename = $directory . '/backup.json.gz';

        try {
            new JsonBackup($filename, $sourceAccountId, $this->DB, $this->Prefix, '5.0.0')->run();

            $analyzer = new JsonBackupAnalyzer($filename, '5.0.0');

            $this->assertTrue($analyzer->fileIsOkay(), implode("\n", $analyzer->errors()));
            $this->assertSame(1, $analyzer->count('runalyze_training'));
            $this->assertSame(1, $analyzer->count('runalyze_activity_tag'));

            $importer = new JsonImporter($filename, $this->DB, $targetAccountId, $this->Prefix, new FakeTranslator(), $this->legacyCache);
            $importer->importData();

            $this->assertSame(1, $this->DB->getTransactionNestingLevel());
            $restoredSportId = (int) $this->DB->fetchOne('SELECT id FROM runalyze_sport WHERE accountid = ?', [$targetAccountId]);
            $restoredTypeId = $this->assertRestoredEntity('type', $typeId, $targetAccountId, [
                'sportid' => $restoredSportId,
            ]);
            $restoredRouteId = $this->assertRestoredEntity('route', $routeId, $targetAccountId);
            $restoredEquipmentTypeId = $this->assertRestoredEntity('equipment_type', $equipmentTypeId, $targetAccountId);
            $this->assertSame($restoredSportId, $this->assertRestoredEntity('sport', $sportId, $targetAccountId, [
                'default_typeid' => $restoredTypeId,
                'main_equipmenttypeid' => $restoredEquipmentTypeId,
            ]));
            $restoredEquipmentId = $this->assertRestoredEntity('equipment', $equipmentId, $targetAccountId, [
                'typeid' => $restoredEquipmentTypeId,
            ]);
            $restoredTagId = $this->assertRestoredEntity('tag', $tagId, $targetAccountId);
            $restoredActivityId = $this->assertRestoredEntity('training', $activityId, $targetAccountId, [
                'sportid' => $restoredSportId,
                'typeid' => $restoredTypeId,
                'routeid' => $restoredRouteId,
            ]);
            $this->assertRestoredEntity('user', $userId, $targetAccountId);

            foreach (['trackdata', 'hrv', 'swimdata', 'raceresult'] as $table) {
                $activityColumn = $table === 'raceresult' ? 'activity_id' : 'activityid';
                $sql = 'SELECT * FROM runalyze_' . $table . ' WHERE accountid = ?';
                $sourceRow = $this->DB->fetchAssociative($sql, [$sourceAccountId]);
                $this->assertIsArray($sourceRow);
                $this->assertSame([array_replace($sourceRow, [
                    'accountid' => $targetAccountId,
                    $activityColumn => $restoredActivityId,
                ])], $this->DB->fetchAllAssociative($sql, [$targetAccountId]), $table);
            }

            $this->assertEquals([[$restoredSportId, $restoredEquipmentTypeId]], $this->DB->fetchAllNumeric('SELECT sportid, equipment_typeid FROM runalyze_equipment_sport WHERE equipment_typeid = ?', [$restoredEquipmentTypeId]));
            $this->assertEquals([[$restoredSportId, $restoredEquipmentId]], $this->DB->fetchAllNumeric('SELECT sportid, equipment_id FROM runalyze_equipment_to_sport WHERE equipment_id = ?', [$restoredEquipmentId]));
            $this->assertEquals([[$restoredActivityId, $restoredEquipmentId]], $this->DB->fetchAllNumeric('SELECT activityid, equipmentid FROM runalyze_activity_equipment WHERE activityid = ?', [$restoredActivityId]));
            $this->assertEquals([[$restoredActivityId, $restoredTagId]], $this->DB->fetchAllNumeric('SELECT activityid, tagid FROM runalyze_activity_tag WHERE activityid = ?', [$restoredActivityId]));

            $this->assertEquals([[$activityId, $equipmentId]], $this->DB->fetchAllNumeric('SELECT activityid, equipmentid FROM runalyze_activity_equipment WHERE activityid = ?', [$activityId]));
            $this->assertEquals([[$activityId, $tagId]], $this->DB->fetchAllNumeric('SELECT activityid, tagid FROM runalyze_activity_tag WHERE activityid = ?', [$activityId]));
            $this->assertSame('backup-roundtrip-target', $this->DB->fetchOne('SELECT username FROM runalyze_account WHERE id = ?', [$targetAccountId]));
        } finally {
            new Filesystem()->remove($directory);
        }
    }

    /**
     * @param array<string, mixed> $values
     */
    private function insertRoundTripEntity(string $table, array $values): int
    {
        $this->DB->insert('runalyze_' . $table, $values);

        return (int) $this->DB->lastInsertId();
    }

    /**
     * @param array<string, int> $remappedReferences
     */
    private function assertRestoredEntity(string $table, int $sourceId, int $targetAccountId, array $remappedReferences = []): int
    {
        $source = $this->DB->fetchAssociative('SELECT * FROM runalyze_' . $table . ' WHERE id = ?', [$sourceId]);
        $this->assertIsArray($source);

        $restored = $this->DB->fetchAllAssociative('SELECT * FROM runalyze_' . $table . ' WHERE accountid = ?', [$targetAccountId]);
        $this->assertCount(1, $restored, $table);
        $restoredId = (int) $restored[0]['id'];
        $this->assertNotSame($sourceId, $restoredId, $table);
        $this->assertSame(array_replace($source, [
            'id' => $restored[0]['id'],
            'accountid' => $targetAccountId,
            ...$remappedReferences,
        ]), $restored[0], $table);

        return $restoredId;
    }

    public function testUpdates(): void
    {
        $this->DB->executeStatement('INSERT INTO `runalyze_conf` (`category`, `key`, `value`, `accountid`) VALUES (?, ?, ?, ?)', ['test-data', 'TEST_CONF', 'false', $this->AccountID]);

        $this->DB->executeStatement('INSERT INTO `runalyze_plugin` (`key`, `active`, `order`, `accountid`) VALUES (?, ?, ?, ?)', ['RunalyzePluginTool_TEST', 0, 3, $this->AccountID]);

        $pluginId = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_plugin_conf` (`pluginid`, `config`, `value`) VALUES (?, ?, ?)', [$pluginId, 'test_one', 2]);
        $this->DB->executeStatement('INSERT INTO `runalyze_plugin_conf` (`pluginid`, `config`, `value`) VALUES (?, ?, ?)', [$pluginId, 'test_two', 1]);

        $this->DB->executeStatement('INSERT INTO `runalyze_dataset` (`keyid`, `active`, `style`, `position`, `accountid`) VALUES (?, ?, ?, ?, ?)', [1, 1, '', 1, $this->AccountID]);

        // Act
        $Importer = new JsonImporter($this->Base . 'default-update.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator(), $this->legacyCache);
        $Importer->enableOverwritingConfig();
        $Importer->enableOverwritingDataset();
        $Importer->enableOverwritingPlugins();
        $Importer->importData();
        $this->assertTrue($this->DB->isTransactionActive());

        // Assert
        $this->assertEquals('true', $this->DB->executeQuery('SELECT `value` FROM `runalyze_conf` WHERE `accountid`=' . $this->AccountID . ' AND `key`="TEST_CONF" LIMIT 1')->fetchOne());
        $this->assertEquals([1, 42], $this->DB->executeQuery('SELECT `active`, `order` FROM `runalyze_plugin` WHERE `accountid`=' . $this->AccountID . ' AND `key`="RunalyzePluginTool_TEST" LIMIT 1')->fetchNumeric());
        $this->assertEquals('1', $this->DB->executeQuery('SELECT `value` FROM `runalyze_plugin_conf` WHERE `pluginid`=' . $pluginId . ' AND `config`="test_one" LIMIT 1')->fetchOne());
        $this->assertEquals('2', $this->DB->executeQuery('SELECT `value` FROM `runalyze_plugin_conf` WHERE `pluginid`=' . $pluginId . ' AND `config`="test_two" LIMIT 1')->fetchOne());
        $this->assertEquals([0, 'width:auto;', 42], $this->DB->executeQuery('SELECT `active`, `style`, `position` FROM `runalyze_dataset` WHERE `accountid`=' . $this->AccountID . ' AND `keyid`=1')->fetchNumeric());
    }

    public function testExplicitConfigurationSynchronizationPreparesMissingSettingsForImport(): void
    {
        $this->DB->executeStatement('DELETE FROM runalyze_conf WHERE accountid IN (0, 1) AND `key` IN ("MAINSPORT", "RUNNINGSPORT", "DISTANCE_UNIT_SYSTEM", "OBSOLETE_IMPORT_KEY", "CUSTOM_IMPORT_KEY")');
        $this->DB->executeStatement('INSERT INTO runalyze_conf (`category`, `key`, `value`, accountid) VALUES (?, ?, ?, ?)', ['general', 'DISTANCE_UNIT_SYSTEM', 'imperial', 1]);
        $this->DB->executeStatement('INSERT INTO runalyze_conf (`category`, `key`, `value`, accountid) VALUES (?, ?, ?, ?)', ['general', 'OBSOLETE_IMPORT_KEY', 'obsolete', 1]);
        $this->DB->executeStatement('INSERT INTO runalyze_conf (`category`, `key`, `value`, accountid) VALUES (?, ?, ?, ?)', ['custom', 'CUSTOM_IMPORT_KEY', 'custom', 1]);
        $this->DB->executeStatement('INSERT INTO runalyze_conf (`category`, `key`, `value`, accountid) VALUES (?, ?, ?, ?)', ['general', 'OBSOLETE_IMPORT_KEY', 'other', 0]);

        $sportId = $this->insertRoundTripEntity('sport', [
            'accountid' => 1,
            'name' => 'Synchronized backup sport',
        ]);
        $filename = tempnam(sys_get_temp_dir(), 'runalyze-import-');
        $this->assertNotFalse($filename);

        try {
            $this->writeImportArchive($filename, [
                'version=test',
                '',
                '{"TABLE":"runalyze_sport"}',
                '{"987654":{"name":"Synchronized backup sport"}}',
                '',
                '{"TABLE":"runalyze_conf"}',
                '{"1":{"key":"MAINSPORT","value":"987654"}}',
                '{"2":{"key":"RUNNINGSPORT","value":"987654"}}',
                '{"3":{"key":"OBSOLETE_IMPORT_KEY","value":"ignored"}}',
                '',
            ]);

            $importer = new JsonImporter($filename, $this->DB, 1, $this->Prefix, new FakeTranslator(), $this->legacyCache);
            $importer->enableOverwritingConfig();
            $importer->importData(synchronizeConfiguration: true);

            $select = 'SELECT `value` FROM runalyze_conf WHERE accountid = ? AND `key` = ?';
            $this->assertSame((string) $sportId, $this->DB->fetchOne($select, [1, 'MAINSPORT']));
            $this->assertSame((string) $sportId, $this->DB->fetchOne($select, [1, 'RUNNINGSPORT']));
            $this->assertSame('imperial', $this->DB->fetchOne($select, [1, 'DISTANCE_UNIT_SYSTEM']));
            $this->assertFalse($this->DB->fetchOne($select, [1, 'OBSOLETE_IMPORT_KEY']));
            $this->assertSame('custom', $this->DB->fetchOne($select, [1, 'CUSTOM_IMPORT_KEY']));
            $this->assertSame('other', $this->DB->fetchOne($select, [0, 'OBSOLETE_IMPORT_KEY']));
            $this->assertFalse($this->DB->fetchOne($select, [0, 'MAINSPORT']));

            $rows = $this->DB->fetchAllAssociative('SELECT * FROM runalyze_conf WHERE accountid = 1 ORDER BY id');
            $second = new JsonImporter($this->Base . 'default-empty.json.gz', $this->DB, 1, $this->Prefix, new FakeTranslator(), $this->legacyCache);
            $second->importData(synchronizeConfiguration: true);
            $this->assertSame($rows, $this->DB->fetchAllAssociative('SELECT * FROM runalyze_conf WHERE accountid = 1 ORDER BY id'));
            $this->assertSame('Nothing changed.', $second->resultsAsString());
        } finally {
            unlink($filename);
        }
    }

    public function testConfigurationSynchronizationRollsBackWithFailedImport(): void
    {
        $this->DB->executeStatement('DELETE FROM runalyze_conf WHERE accountid = ? AND `key` = ?', [$this->AccountID, 'MAINSPORT']);
        $this->DB->executeStatement('INSERT INTO runalyze_conf (`category`, `key`, `value`, accountid) VALUES (?, ?, ?, ?)', ['general', 'OBSOLETE_IMPORT_KEY', 'obsolete', $this->AccountID]);

        $rows = $this->DB->fetchAllAssociative('SELECT * FROM runalyze_conf WHERE accountid = ? ORDER BY id', [$this->AccountID]);
        $filename = tempnam(sys_get_temp_dir(), 'runalyze-import-');
        $this->assertNotFalse($filename);

        try {
            $this->writeImportArchive($filename, [
                'version=test',
                '',
                '{"TABLE":"runalyze_sport"}',
                '{"1":{"name":"Invalid configuration backup sport"}}',
                '{"2":{"name":"Invalid second sport","img":"unknown.gif"}}',
                '',
            ]);

            $cache = $this->createMock(LegacyCache::class);
            $cache->expects($this->never())->method('clearAccount');
            $importer = new JsonImporter($filename, $this->DB, $this->AccountID, $this->Prefix, new FakeTranslator(), $cache);

            try {
                $importer->importData(synchronizeConfiguration: true);
                $this->fail('The incomplete backup must not be imported.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('Backup row does not match the prepared columns.', $exception->getMessage());
            }

            $this->assertSame(1, $this->DB->getTransactionNestingLevel());
            $this->assertSame($rows, $this->DB->fetchAllAssociative('SELECT * FROM runalyze_conf WHERE accountid = ? ORDER BY id', [$this->AccountID]));
        } finally {
            unlink($filename);
        }
    }

    public function testPartialBackupOnlyRemapsSportSettingsPresentInTheArchive(): void
    {
        $this->DB->executeStatement('DELETE FROM runalyze_conf WHERE accountid = ? AND `key` IN ("MAINSPORT", "RUNNINGSPORT")', [$this->AccountID]);
        foreach (['MAINSPORT', 'RUNNINGSPORT'] as $key) {
            $this->DB->executeStatement('INSERT INTO runalyze_conf (`category`, `key`, `value`, accountid) VALUES (?, ?, ?, ?)', ['general', $key, '987654', $this->AccountID]);
        }

        $sportId = $this->insertRoundTripEntity('sport', [
            'accountid' => $this->AccountID,
            'name' => 'Partial backup sport',
        ]);
        $filename = tempnam(sys_get_temp_dir(), 'runalyze-import-');
        $this->assertNotFalse($filename);

        try {
            $this->writeImportArchive($filename, [
                'version=test',
                '',
                '{"TABLE":"runalyze_conf"}',
                '{"1":{"key":"MAINSPORT","value":"987654"}}',
                '',
                '{"TABLE":"runalyze_sport"}',
                '{"987654":{"name":"Partial backup sport"}}',
                '',
            ]);

            $importer = new JsonImporter($filename, $this->DB, $this->AccountID, $this->Prefix, new FakeTranslator(), $this->legacyCache);
            $importer->enableOverwritingConfig();
            $importer->importData();

            $select = 'SELECT `value` FROM runalyze_conf WHERE accountid = ? AND `key` = ?';
            $this->assertSame((string) $sportId, $this->DB->fetchOne($select, [$this->AccountID, 'MAINSPORT']));
            $this->assertSame('987654', $this->DB->fetchOne($select, [$this->AccountID, 'RUNNINGSPORT']));
        } finally {
            unlink($filename);
        }
    }

    public function testRemapsConfigurationReferencesOnlyForImportAccount(): void
    {
        $translator = new FakeTranslator();
        $this->DB->executeStatement('DELETE FROM `runalyze_conf` WHERE `accountid` IN (0, 1) AND `key` IN ("MAINSPORT", "RUNNINGSPORT")');
        $this->DB->executeStatement('INSERT INTO `runalyze_conf` (`category`, `key`, `value`, `accountid`) VALUES (?, ?, ?, ?)', ['general', 'MAINSPORT', '1', 1]);
        $this->DB->executeStatement('INSERT INTO `runalyze_conf` (`category`, `key`, `value`, `accountid`) VALUES (?, ?, ?, ?)', ['general', 'MAINSPORT', '987654', 0]);
        $this->DB->executeStatement('INSERT INTO `runalyze_conf` (`category`, `key`, `value`, `accountid`) VALUES (?, ?, ?, ?)', ['general', 'RUNNINGSPORT', '987654', 0]);

        $this->DB->executeStatement('INSERT INTO `runalyze_sport` (`name`, `accountid`) VALUES (?, ?)', ['Imported reference sport', 1]);

        $sportId = (int) $this->DB->lastInsertId();

        $filename = tempnam(sys_get_temp_dir(), 'runalyze-import-');
        $this->assertNotFalse($filename);

        try {
            $backup = gzencode(
                "version=test\n\n"
                . '{"TABLE":"runalyze_sport"}' . "\n"
                . '{"987654":{"name":"Imported reference sport"}}' . "\n\n"
                . '{"TABLE":"runalyze_conf"}' . "\n"
                . '{"1":{"key":"MAINSPORT","value":"987654"}}' . "\n\n"
            );
            $this->assertNotFalse($backup);
            $this->assertNotFalse(file_put_contents($filename, $backup));

            $importer = new JsonImporter($filename, $this->DB, 1, $this->Prefix, $translator, $this->legacyCache);
            $importer->enableOverwritingConfig();
            $importer->importData();

            $select = 'SELECT `value` FROM `runalyze_conf` WHERE `accountid`=? AND `key`=?';
            $this->assertSame((string) $sportId, $this->DB->fetchOne($select, [1, 'MAINSPORT']));
            $this->assertSame('987654', $this->DB->fetchOne($select, [0, 'MAINSPORT']));
            $this->assertSame('987654', $this->DB->fetchOne($select, [0, 'RUNNINGSPORT']));
            $this->assertFalse($this->DB->fetchOne($select, [1, 'RUNNINGSPORT']));
        } finally {
            unlink($filename);
        }
    }

    public function testInserts(): void
    {
        $this->DB->executeStatement('INSERT INTO `runalyze_sport` (`name`, `accountid`) VALUES (?, ?)', ['ID-Increaser 1', $this->AccountID]);
        $this->DB->executeStatement('INSERT INTO `runalyze_sport` (`name`, `accountid`) VALUES (?, ?)', ['ID-Increaser 2', $this->AccountID]);
        $this->DB->executeStatement('INSERT INTO `runalyze_sport` (`name`, `accountid`) VALUES (?, ?)', ['Testsport', $this->AccountID]);

        $sportId = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_type` (`name`, `sportid`, `accountid`) VALUES (?, ?, ?)', ['ID-Increaser 1', $sportId, $this->AccountID]);
        $this->DB->executeStatement('INSERT INTO `runalyze_type` (`name`, `sportid`, `accountid`) VALUES (?, ?, ?)', ['ID-Increaser 2', $sportId, $this->AccountID]);
        $this->DB->executeStatement('INSERT INTO `runalyze_type` (`name`, `sportid`, `accountid`) VALUES (?, ?, ?)', ['Testtype', $sportId, $this->AccountID]);

        $typeId = $this->DB->lastInsertId();

        // Act
        $Importer = new JsonImporter($this->Base . 'default-insert.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator(), $this->legacyCache);
        $Importer->importData();

        // Check nothing changed
        $this->assertEquals($sportId, $this->DB->executeQuery('SELECT `id` FROM `runalyze_sport` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Testsport"')->fetchOne());
        $this->assertEquals($typeId, $this->DB->executeQuery('SELECT `id` FROM `runalyze_type` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Testtype"')->fetchOne());

        // Check existing/new
        $newSportId = $this->DB->executeQuery('SELECT `id` FROM `runalyze_sport` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Newsport"')->fetchOne();
        $newTypeId = $this->DB->executeQuery('SELECT `id` FROM `runalyze_type` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Newtype"')->fetchOne();
        $newTypesSportId = $this->DB->executeQuery('SELECT `sportid` FROM `runalyze_type` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Newtype"')->fetchOne();

        $this->assertNotFalse($newSportId, 'Newsport was not imported.');
        $this->assertNotFalse($newTypeId, 'Newtype was not imported.');
        $this->assertEquals($newSportId, $newTypesSportId, 'Newtype must reference the remapped ID of Newsport.');

        // Check inserts
        $this->assertEquals(
            [1234567890, 70, 45, 205],
            $this->DB->executeQuery('SELECT `time`, `weight`, `pulse_rest`, `pulse_max` FROM `runalyze_user` WHERE `accountid`=' . $this->AccountID . ' AND `time`="1234567890" LIMIT 1')->fetchNumeric()
        );
        $this->assertEquals(
            [1234567890, $sportId, $typeId, 900],
            $this->DB->executeQuery('SELECT `time`, `sportid`, `typeid`, `s` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-1" LIMIT 1')->fetchNumeric()
        );
        $this->assertEquals(
            [1234567890, $newSportId, $newTypeId, 1500],
            $this->DB->executeQuery('SELECT `time`, `sportid`, `typeid`, `s` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-RACE" LIMIT 1')->fetchNumeric()
        );

        $competitionId = $this->DB->executeQuery('SELECT `id` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-RACE" LIMIT 1')->fetchOne();

        $this->assertEquals(
            [10.00, 2400],
            $this->DB->executeQuery('SELECT `official_distance`, `official_time` FROM `runalyze_raceresult` WHERE `activity_id`=' . $competitionId . ' LIMIT 1')->fetchNumeric()
        );
    }

    public function testWithEquipment(): void
    {
        $Importer = new JsonImporter($this->Base . 'with-equipment.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator(), $this->legacyCache);
        $Importer->importData();

        $SportA = $this->DB->executeQuery('SELECT `id` FROM `runalyze_sport` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Sport A"')->fetchOne();
        $SportB = $this->DB->executeQuery('SELECT `id` FROM `runalyze_sport` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Sport B"')->fetchOne();

        $TypeA = $this->DB->executeQuery('SELECT `id` FROM `runalyze_equipment_type` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Typ A"')->fetchOne();
        $TypeAB = $this->DB->executeQuery('SELECT `id` FROM `runalyze_equipment_type` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Typ AB"')->fetchOne();

        $Activity1 = $this->DB->executeQuery('SELECT `id` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-1"')->fetchOne();
        $Activity2 = $this->DB->executeQuery('SELECT `id` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-2"')->fetchOne();
        $Activity3 = $this->DB->executeQuery('SELECT `id` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-3"')->fetchOne();

        $EquipmentA1 = $this->DB->executeQuery('SELECT `id` FROM `runalyze_equipment` WHERE `accountid`=' . $this->AccountID . ' AND `name`="A1"')->fetchOne();
        $EquipmentAB1 = $this->DB->executeQuery('SELECT `id` FROM `runalyze_equipment` WHERE `accountid`=' . $this->AccountID . ' AND `name`="AB1"')->fetchOne();
        $EquipmentAB2 = $this->DB->executeQuery('SELECT `id` FROM `runalyze_equipment` WHERE `accountid`=' . $this->AccountID . ' AND `name`="AB2"')->fetchOne();

        $TagA = $this->DB->executeQuery('SELECT `id` FROM `runalyze_tag` WHERE `accountid`=' . $this->AccountID . ' AND `tag`="TagA"')->fetchOne();
        $TagB = $this->DB->executeQuery('SELECT `id` FROM `runalyze_tag` WHERE `accountid`=' . $this->AccountID . ' AND `tag`="TagB"')->fetchOne();

        $this->assertEquals([
            [$SportA, $TypeA],
            [$SportA, $TypeAB],
            [$SportB, $TypeAB],
        ], $this->DB->executeQuery('SELECT `sportid`, `equipment_typeid` FROM `runalyze_equipment_sport`')
            ->fetchAllNumeric());

        $this->assertEquals($TypeA, $this->DB->executeQuery('SELECT `typeid` FROM `runalyze_equipment` WHERE `accountid`=' . $this->AccountID . ' AND `name`="A1"')->fetchOne());
        $this->assertEquals($TypeAB, $this->DB->executeQuery('SELECT `typeid` FROM `runalyze_equipment` WHERE `accountid`=' . $this->AccountID . ' AND `name`="AB1"')->fetchOne());
        $this->assertEquals($TypeAB, $this->DB->executeQuery('SELECT `typeid` FROM `runalyze_equipment` WHERE `accountid`=' . $this->AccountID . ' AND `name`="AB2"')->fetchOne());

        $this->assertEquals([$EquipmentA1], $this->DB->executeQuery('SELECT `equipmentid` FROM `runalyze_activity_equipment` WHERE `activityid`=' . $Activity1)->fetchFirstColumn());
        $this->assertEquals([$EquipmentA1, $EquipmentAB1, $EquipmentAB2], $this->DB->executeQuery('SELECT `equipmentid` FROM `runalyze_activity_equipment` WHERE `activityid`=' . $Activity2)->fetchFirstColumn());
        $this->assertEquals([$EquipmentAB1], $this->DB->executeQuery('SELECT `equipmentid` FROM `runalyze_activity_equipment` WHERE `activityid`=' . $Activity3)->fetchFirstColumn());

        $this->assertEquals([$TagA], $this->DB->executeQuery('SELECT `tagid` FROM `runalyze_activity_tag` WHERE `activityid`=' . $Activity1)->fetchFirstColumn());
        $this->assertEquals([$TagA, $TagB], $this->DB->executeQuery('SELECT `tagid` FROM `runalyze_activity_tag` WHERE `activityid`=' . $Activity2)->fetchFirstColumn());
        $this->assertEquals([$TagB], $this->DB->executeQuery('SELECT `tagid` FROM `runalyze_activity_tag` WHERE `activityid`=' . $Activity3)->fetchFirstColumn());
    }

    public function testWithExistingEquipmentAndTags(): void
    {
        $this->DB->executeStatement('INSERT INTO `runalyze_sport` (`name`, `accountid`) VALUES("Sport A", ' . $this->AccountID . ')');
        $ExistingSportA = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_equipment_type` (`name`, `accountid`) VALUES("Typ A", ' . $this->AccountID . ')');
        $ExistingTypeA = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_equipment_type` (`name`, `accountid`) VALUES("Typ AB", ' . $this->AccountID . ')');
        $ExistingTypeAB = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_equipment_sport` (`sportid`, `equipment_typeid`) VALUES(' . $ExistingSportA . ', ' . $ExistingTypeA . ')');
        $this->DB->executeStatement('INSERT INTO `runalyze_tag` (`tag`, `accountid`) VALUES("Tag A", ' . $this->AccountID . ')');

        $ExistingTagA = $this->DB->lastInsertId();

        $Importer = new JsonImporter($this->Base . 'with-equipment.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator(), $this->legacyCache);
        $Importer->importData();

        $SportA = $this->DB->executeQuery('SELECT `id` FROM `runalyze_sport` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Sport A"')->fetchOne();
        $SportB = $this->DB->executeQuery('SELECT `id` FROM `runalyze_sport` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Sport B"')->fetchOne();
        $this->assertEquals($ExistingSportA, $SportA);

        $TypeA = $this->DB->executeQuery('SELECT `id` FROM `runalyze_equipment_type` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Typ A"')->fetchOne();
        $TypeAB = $this->DB->executeQuery('SELECT `id` FROM `runalyze_equipment_type` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Typ AB"')->fetchOne();
        $this->assertEquals($ExistingTypeA, $TypeA);
        $this->assertEquals($ExistingTypeAB, $TypeAB);

        $TagA = $this->DB->executeQuery('SELECT `id` FROM `runalyze_tag` WHERE `accountid`=' . $this->AccountID . ' AND `tag`="Tag A"')->fetchOne();
        $this->DB->executeQuery('SELECT `id` FROM `runalyze_tag` WHERE `accountid`=' . $this->AccountID . ' AND `tag`="Tag B"')->fetchOne();
        $this->assertEquals($ExistingTagA, $TagA);

        $this->assertEquals([
            [$SportA, $TypeA],
            [$SportA, $TypeAB],
            [$SportB, $TypeAB],
        ], $this->DB->executeQuery('SELECT `sportid`, `equipment_typeid` FROM `runalyze_equipment_sport`')
            ->fetchAllNumeric());
    }

    public function testWithExistingInternalSport(): void
    {
        $this->DB->executeStatement('INSERT INTO `runalyze_sport` (`name`, `accountid`, `internal_sport_id`) VALUES("Foobar", ' . $this->AccountID . ', 1)');
        $foobarSportId = $this->DB->lastInsertId();

        $importer = new JsonImporter($this->Base . 'with-equipment.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator(), $this->legacyCache);
        $importer->importData();

        $notInsertedSportId = $this->DB->executeQuery('SELECT `id` FROM `runalyze_sport` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Sport A"')->fetchOne();
        $newSportId = $this->DB->executeQuery('SELECT `id` FROM `runalyze_sport` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Sport B"')->fetchOne();
        $this->assertFalse($notInsertedSportId);

        $sportOfActivity1 = $this->DB->executeQuery('SELECT `sportid` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-1"')->fetchOne();
        $sportOfActivity2 = $this->DB->executeQuery('SELECT `sportid` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-2"')->fetchOne();
        $sportOfActivity3 = $this->DB->executeQuery('SELECT `sportid` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-3"')->fetchOne();

        $this->assertEquals($foobarSportId, $sportOfActivity1);
        $this->assertEquals($foobarSportId, $sportOfActivity2);
        $this->assertEquals($newSportId, $sportOfActivity3);
    }

    /**
     * Test deletes
     */
    public function testDontDeleteTooMuch(): void
    {
        // Data of account 0
        $this->DB->executeStatement('INSERT INTO `runalyze_equipment_type` (`accountid`,`name`) VALUES(0, "")');
        $FirstEquipmentType = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_equipment` (`accountid`,`typeid`,`name`,`notes`) VALUES(0, ' . $FirstEquipmentType . ', "", "")');
        $FirstEquipment = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_route` (`accountid`) VALUES(0)');
        $FirstRoute = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_training` (`accountid`,`routeid`, `time`, `sportid`, `s`) VALUES(0, ' . $FirstRoute . ', 1477839906, ' . new General(new FakeTranslator())->runningSport() . ', 2)');
        $FirstTraining = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_trackdata` (`accountid`,`activityid`) VALUES(0, ' . $FirstTraining . ')');
        $this->DB->executeStatement('INSERT INTO `runalyze_swimdata` (`accountid`,`activityid`) VALUES(0, ' . $FirstTraining . ')');
        $this->DB->executeStatement('INSERT INTO `runalyze_hrv` (`accountid`,`activityid`) VALUES(0, ' . $FirstTraining . ')');
        $this->DB->executeStatement('INSERT INTO `runalyze_activity_equipment` (`activityid`,`equipmentid`) VALUES(' . $FirstTraining . ', ' . $FirstEquipment . ')');
        $this->DB->executeStatement('INSERT INTO `runalyze_tag` (`accountid`,`tag`) VALUES(0, "")');

        $FirstTag = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_activity_tag` (`activityid`,`tagid`) VALUES(' . $FirstTraining . ', ' . $FirstTag . ')');

        // Data of account 1
        $this->DB->executeStatement('INSERT INTO `runalyze_equipment_type` (`accountid`,`name`) VALUES(1, "")');

        $SecondEquipmentType = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_equipment` (`accountid`,`typeid`,`name`,`notes`) VALUES(1, ' . $SecondEquipmentType . ', "", "")');
        $SecondEquipment = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_route` (`accountid`) VALUES(1)');
        $SecondRoute = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_training` (`accountid`,`routeid`, `time`, `sportid`, `s`) VALUES(1, ' . $SecondRoute . ', 1477839906, ' . new General(new FakeTranslator())->runningSport() . ', 2)');
        $SecondTraining = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_trackdata` (`accountid`,`activityid`) VALUES(1, ' . $SecondTraining . ')');
        $this->DB->executeStatement('INSERT INTO `runalyze_swimdata` (`accountid`,`activityid`) VALUES(1, ' . $SecondTraining . ')');
        $this->DB->executeStatement('INSERT INTO `runalyze_hrv` (`accountid`,`activityid`) VALUES(1, ' . $SecondTraining . ')');
        $this->DB->executeStatement('INSERT INTO `runalyze_activity_equipment` (`activityid`,`equipmentid`) VALUES(' . $SecondTraining . ', ' . $SecondEquipment . ')');
        $this->DB->executeStatement('INSERT INTO `runalyze_tag` (`accountid`,`tag`) VALUES(1, "")');

        $SecondTag = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_activity_tag` (`activityid`,`tagid`) VALUES(' . $SecondTraining . ', ' . $SecondTag . ')');

        $Importer = new JsonImporter($this->Base . 'default-empty.json.gz', $this->DB, 0, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator(), $this->legacyCache);
        $Importer->deleteOldActivities();

        $this->assertEquals(0, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_route` WHERE `accountid`=0')->fetchOne());
        $this->assertEquals(0, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_training` WHERE `accountid`=0')->fetchOne());
        $this->assertEquals(0, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_trackdata` WHERE `accountid`=0')->fetchOne());
        $this->assertEquals(0, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_swimdata` WHERE `accountid`=0')->fetchOne());
        $this->assertEquals(0, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_hrv` WHERE `accountid`=0')->fetchOne());
        $this->assertEquals(0, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_activity_equipment` WHERE `equipmentid`=' . $FirstEquipment)->fetchOne());
        $this->assertEquals(0, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_activity_tag` WHERE `tagid`=' . $FirstTag)->fetchOne());

        $this->assertEquals(1, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_route` WHERE `accountid`=1')->fetchOne());
        $this->assertEquals(1, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_training` WHERE `accountid`=1')->fetchOne());
        $this->assertEquals(1, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_trackdata` WHERE `accountid`=1')->fetchOne());
        $this->assertEquals(1, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_swimdata` WHERE `accountid`=1')->fetchOne());
        $this->assertEquals(1, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_hrv` WHERE `accountid`=1')->fetchOne());
        $this->assertEquals(1, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_activity_equipment` WHERE `equipmentid`=' . $SecondEquipment)->fetchOne());
        $this->assertEquals(1, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_activity_tag` WHERE `tagid`=' . $SecondTag)->fetchOne());
    }

    public function testSettingsOfMissingPluginsAreSkipped(): void
    {
        $this->DB->executeStatement('INSERT INTO `runalyze_plugin` (`key`, `active`, `order`, `accountid`) VALUES (?, ?, ?, ?)', ['RunalyzePluginTool_TEST', 0, 3, $this->AccountID]);
        $pluginId = (int) $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_plugin_conf` (`pluginid`, `config`, `value`) VALUES (?, ?, ?)', [$pluginId, 'color', 'red']);
        $filename = tempnam(sys_get_temp_dir(), 'runalyze-import-');
        $this->assertNotFalse($filename);

        try {
            $this->writeImportArchive($filename, [
                'version=test',
                '',
                '{"TABLE":"runalyze_plugin"}',
                '{"500":{"key":"RunalyzePluginTool_TEST","active":1,"order":7}}',
                '{"501":{"key":"NotInstalled","active":1,"order":8}}',
                '',
                '{"TABLE":"runalyze_plugin_conf"}',
                '{"900":{"pluginid":501,"config":"color","value":"blue"}}',
                '{"901":{"pluginid":' . $pluginId . ',"config":"color","value":"green"}}',
                '',
                '{"TABLE":"runalyze_dataset"}',
                '',
            ]);

            $importer = new JsonImporter($filename, $this->DB, $this->AccountID, $this->Prefix, new FakeTranslator(), $this->legacyCache);
            $importer->enableOverwritingPlugins();
            $importer->enableOverwritingDataset();
            $importer->importData();

            $this->assertEquals([1, 7], $this->DB->fetchNumeric('SELECT `active`, `order` FROM runalyze_plugin WHERE id = ?', [$pluginId]));
            $this->assertSame('red', $this->DB->fetchOne('SELECT `value` FROM runalyze_plugin_conf WHERE pluginid = ?', [$pluginId]));
            $this->assertFalse($this->DB->fetchOne('SELECT id FROM runalyze_plugin WHERE `key` = "NotInstalled"'));
        } finally {
            unlink($filename);
        }
    }
}
