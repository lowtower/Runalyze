<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\Backup;

use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonImporter;
use Runalyze\Configuration;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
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

    protected function setUp(): void
    {
        parent::setUp();

        $this->Base = __DIR__ . '/../../../../testfiles/backup/';
        $connection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $connection);
        $this->DB = $connection;
        $this->DB->beginTransaction();

        $this->AccountID = 1;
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
        $this->DB->executeStatement('INSERT INTO `runalyze_training` (`sportid`, `time`, `distance`, `accountid`, `s`) VALUES (?, ?, ?, ?, ?)', [1, time() - DAY_IN_S, 15, $this->AccountID, 2]);
        $this->DB->executeStatement('INSERT INTO `runalyze_training` (`sportid`, `time`, `distance`, `accountid`, `s`) VALUES (?, ?, ?, ?, ?)', [1, time(), 10, $this->AccountID, 2]);

        return 2;
    }

    private function fillDummyUser(): int
    {
        $this->DB->executeStatement('INSERT INTO `runalyze_user` (`time`, `weight`, `accountid`) VALUES (?, ?, ?)', [time() - DAY_IN_S, 72, $this->AccountID]);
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

        $Importer = new JsonImporter($this->Base . 'default-empty.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator());
        $Importer->deleteOldActivities();

        $this->assertEquals(0, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID)->fetchOne());
        $this->assertEquals($numUser, $this->DB->executeQuery('SELECT COUNT(*) FROM `runalyze_user` WHERE `accountid`=' . $this->AccountID)->fetchOne());
    }

    public function testImportResultsUseExplicitTranslatorWithoutRegistry(): void
    {
        $this->fillDummyTrainings();
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')
            ->willReturnCallback(static fn (string $id): string => 'translated-' . $id);
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
            $importer = new JsonImporter($this->Base . 'default-empty.json.gz', $this->DB, $this->AccountID, $this->Prefix, $translator);
            $importer->deleteOldActivities();

            $this->assertStringContainsString('<strong>translated-Activities</strong>: 2 deleted, 0 updated, 0 inserted', $importer->resultsAsString());
            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $property->setValue(null, $originalTranslator);
        }
    }

    public function testDeleteBody(): void
    {
        $numTrainings = $this->fillDummyTrainings();
        $this->fillDummyUser();

        $Importer = new JsonImporter($this->Base . 'default-empty.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator());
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
            $importer = new JsonImporter($filename, $this->DB, $this->AccountID, $this->Prefix, new FakeTranslator());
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

            $retry = new JsonImporter($filename, $this->DB, $this->AccountID, $this->Prefix, new FakeTranslator());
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

    public function testFailedImportWithoutCallerTransactionRollsBackInsertedRows(): void
    {
        $this->DB->rollBack();

        $filename = tempnam(sys_get_temp_dir(), 'runalyze-import-');
        $this->assertNotFalse($filename);

        try {
            $this->writeImportArchive($filename, [
                'version=test',
                '',
                '{"TABLE":"runalyze_sport"}',
                '{"1":{"name":"Rollback-only backup sport"}}',
                '{"2":{"name":"Invalid backup sport","img":"unknown.gif"}}',
                '',
            ]);

            $importer = new JsonImporter($filename, $this->DB, $this->AccountID, $this->Prefix, new FakeTranslator());
            try {
                $importer->importData();
                $this->fail('The incomplete backup must not be imported.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('Backup row does not match the prepared columns.', $exception->getMessage());
            }

            $this->assertFalse($this->DB->isTransactionActive());
            $this->assertFalse($this->DB->fetchOne('SELECT id FROM runalyze_sport WHERE accountid = ? AND name = ?', [$this->AccountID, 'Rollback-only backup sport']));
            $this->assertSame('Nothing changed.', $importer->resultsAsString());
        } finally {
            unlink($filename);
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

            $importer = new JsonImporter($filename, $this->DB, $this->AccountID, $this->Prefix, new FakeTranslator());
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

    public function testUpdates(): void
    {
        $this->DB->executeStatement('INSERT INTO `runalyze_conf` (`category`, `key`, `value`, `accountid`) VALUES (?, ?, ?, ?)', ['test-data', 'TEST_CONF', 'false', $this->AccountID]);

        $this->DB->executeStatement('INSERT INTO `runalyze_plugin` (`key`, `active`, `order`, `accountid`) VALUES (?, ?, ?, ?)', ['RunalyzePluginTool_TEST', 0, 3, $this->AccountID]);

        $pluginId = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_plugin_conf` (`pluginid`, `config`, `value`) VALUES (?, ?, ?)', [$pluginId, 'test_one', 2]);
        $this->DB->executeStatement('INSERT INTO `runalyze_plugin_conf` (`pluginid`, `config`, `value`) VALUES (?, ?, ?)', [$pluginId, 'test_two', 1]);

        $this->DB->executeStatement('INSERT INTO `runalyze_dataset` (`keyid`, `active`, `style`, `position`, `accountid`) VALUES (?, ?, ?, ?, ?)', [1, 1, '', 1, $this->AccountID]);

        // Act
        $Importer = new JsonImporter($this->Base . 'default-update.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator());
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

    public function testRemapsConfigurationReferencesOnlyForImportAccount(): void
    {
        $translator = new FakeTranslator();
        Configuration::General($translator);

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

            $importer = new JsonImporter($filename, $this->DB, 1, $this->Prefix, $translator);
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
        $Importer = new JsonImporter($this->Base . 'default-insert.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator());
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
        $Importer = new JsonImporter($this->Base . 'with-equipment.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator());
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

        $Importer = new JsonImporter($this->Base . 'with-equipment.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator());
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

        $importer = new JsonImporter($this->Base . 'with-equipment.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator());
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
        $this->DB->executeStatement('INSERT INTO `runalyze_training` (`accountid`,`routeid`, `time`, `sportid`, `s`) VALUES(0, ' . $FirstRoute . ', 1477839906, ' . Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport() . ', 2)');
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
        $this->DB->executeStatement('INSERT INTO `runalyze_training` (`accountid`,`routeid`, `time`, `sportid`, `s`) VALUES(1, ' . $SecondRoute . ', 1477839906, ' . Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport() . ', 2)');
        $SecondTraining = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_trackdata` (`accountid`,`activityid`) VALUES(1, ' . $SecondTraining . ')');
        $this->DB->executeStatement('INSERT INTO `runalyze_swimdata` (`accountid`,`activityid`) VALUES(1, ' . $SecondTraining . ')');
        $this->DB->executeStatement('INSERT INTO `runalyze_hrv` (`accountid`,`activityid`) VALUES(1, ' . $SecondTraining . ')');
        $this->DB->executeStatement('INSERT INTO `runalyze_activity_equipment` (`activityid`,`equipmentid`) VALUES(' . $SecondTraining . ', ' . $SecondEquipment . ')');
        $this->DB->executeStatement('INSERT INTO `runalyze_tag` (`accountid`,`tag`) VALUES(1, "")');

        $SecondTag = $this->DB->lastInsertId();
        $this->DB->executeStatement('INSERT INTO `runalyze_activity_tag` (`activityid`,`tagid`) VALUES(' . $SecondTraining . ', ' . $SecondTag . ')');

        $Importer = new JsonImporter($this->Base . 'default-empty.json.gz', $this->DB, 0, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator());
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
}
