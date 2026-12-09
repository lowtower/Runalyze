<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\Backup;

use PDOforRunalyze;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonImporter;
use Runalyze\Configuration;
use Runalyze\Tests\DatabaseTestCase;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class JsonImporterTest extends DatabaseTestCase
{
    protected string $Base;

    #[\Override]
    protected \PDOforRunalyze $DB;

    protected int $AccountID;

    protected string $Prefix = 'runalyze_';

    protected function setUp(): void
    {
        parent::setUp();

        $this->Base = __DIR__ . '/../../../../testfiles/backup/';
        $this->DB = \DB::getInstance();
        $this->AccountID = 1;
    }

    private function fillDummyTrainings(): int
    {
        $statement = $this->DB->prepare('INSERT INTO `runalyze_training` (`sportid`, `time`, `distance`, `accountid`, `s`) VALUES (?, ?, ?, ?, ?)');
        $statement->execute([1, time() - DAY_IN_S, 15, $this->AccountID, 2]);
        $statement->execute([1, time(), 10, $this->AccountID, 2]);

        return 2;
    }

    private function fillDummyUser(): int
    {
        $statement = $this->DB->prepare('INSERT INTO `runalyze_user` (`time`, `weight`, `accountid`) VALUES (?, ?, ?)');
        $statement->execute([time() - DAY_IN_S, 72, $this->AccountID]);
        $statement->execute([time(), 70, $this->AccountID]);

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

        $this->assertEquals(0, $this->DB->query('SELECT COUNT(*) FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID)->fetchColumn());
        $this->assertEquals($numUser, $this->DB->query('SELECT COUNT(*) FROM `runalyze_user` WHERE `accountid`=' . $this->AccountID)->fetchColumn());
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

        $this->assertEquals($numTrainings, $this->DB->query('SELECT COUNT(*) FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID)->fetchColumn());
        $this->assertEquals(0, $this->DB->query('SELECT COUNT(*) FROM `runalyze_user` WHERE `accountid`=' . $this->AccountID)->fetchColumn());
    }

    public function testUpdates(): void
    {
        $insertConf = $this->DB->prepare('INSERT INTO `runalyze_conf` (`category`, `key`, `value`, `accountid`) VALUES (?, ?, ?, ?)');
        $insertConf->execute(['test-data', 'TEST_CONF', 'false', $this->AccountID]);

        $insertPlugin = $this->DB->prepare('INSERT INTO `runalyze_plugin` (`key`, `active`, `order`, `accountid`) VALUES (?, ?, ?, ?)');
        $insertPlugin->execute(['RunalyzePluginTool_TEST', 0, 3, $this->AccountID]);

        $pluginId = $this->DB->lastInsertId();
        $insertPluginConf = $this->DB->prepare('INSERT INTO `runalyze_plugin_conf` (`pluginid`, `config`, `value`) VALUES (?, ?, ?)');
        $insertPluginConf->execute([$pluginId, 'test_one', 2]);
        $insertPluginConf->execute([$pluginId, 'test_two', 1]);

        $insertDataset = $this->DB->prepare('INSERT INTO `runalyze_dataset` (`keyid`, `active`, `style`, `position`, `accountid`) VALUES (?, ?, ?, ?, ?)');
        $insertDataset->execute([1, 1, '', 1, $this->AccountID]);

        // Act
        $Importer = new JsonImporter($this->Base . 'default-update.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator());
        $Importer->enableOverwritingConfig();
        $Importer->enableOverwritingDataset();
        $Importer->enableOverwritingPlugins();
        $Importer->importData();

        // Assert
        $this->assertEquals('true', $this->DB->query('SELECT `value` FROM `runalyze_conf` WHERE `accountid`=' . $this->AccountID . ' AND `key`="TEST_CONF" LIMIT 1')->fetchColumn());
        $this->assertEquals([1, 42], $this->DB->query('SELECT `active`, `order` FROM `runalyze_plugin` WHERE `accountid`=' . $this->AccountID . ' AND `key`="RunalyzePluginTool_TEST" LIMIT 1')->fetch(\PDO::FETCH_NUM));
        $this->assertEquals('1', $this->DB->query('SELECT `value` FROM `runalyze_plugin_conf` WHERE `pluginid`=' . $pluginId . ' AND `config`="test_one" LIMIT 1')->fetchColumn());
        $this->assertEquals('2', $this->DB->query('SELECT `value` FROM `runalyze_plugin_conf` WHERE `pluginid`=' . $pluginId . ' AND `config`="test_two" LIMIT 1')->fetchColumn());
        $this->assertEquals([0, 'width:auto;', 42], $this->DB->query('SELECT `active`, `style`, `position` FROM `runalyze_dataset` WHERE `accountid`=' . $this->AccountID . ' AND `keyid`=1')->fetch(\PDO::FETCH_NUM));
    }

    public function testRemapsConfigurationReferencesOnlyForImportAccount(): void
    {
        $translator = new FakeTranslator();
        Configuration::General($translator);

        $this->DB->exec('DELETE FROM `runalyze_conf` WHERE `accountid` IN (0, 1) AND `key` IN ("MAINSPORT", "RUNNINGSPORT")');
        $insertConf = $this->DB->prepare('INSERT INTO `runalyze_conf` (`category`, `key`, `value`, `accountid`) VALUES (?, ?, ?, ?)');
        $insertConf->execute(['general', 'MAINSPORT', '1', 1]);
        $insertConf->execute(['general', 'MAINSPORT', '987654', 0]);
        $insertConf->execute(['general', 'RUNNINGSPORT', '987654', 0]);

        $insertSport = $this->DB->prepare('INSERT INTO `runalyze_sport` (`name`, `accountid`) VALUES (?, ?)');
        $insertSport->execute(['Imported reference sport', 1]);

        $sportId = (int) $this->DB->lastInsertId();

        $filename = tempnam(sys_get_temp_dir(), 'runalyze-import-');
        $this->assertNotFalse($filename);

        $accountId = new ReflectionProperty(PDOforRunalyze::class, 'accountID');
        $addsAccountId = new ReflectionProperty(PDOforRunalyze::class, 'addsAccountID');
        $previousAccountId = $accountId->getValue($this->DB);
        $previousAddsAccountId = $addsAccountId->getValue($this->DB);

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

            $this->DB->setAccountID(0);
            $this->DB->startAddingAccountID();

            $importer = new JsonImporter($filename, $this->DB, 1, $this->Prefix, $translator);
            $importer->enableOverwritingConfig();
            $importer->importData();

            $select = $this->DB->prepare('SELECT `value` FROM `runalyze_conf` WHERE `accountid`=? AND `key`=?');
            $select->execute([1, 'MAINSPORT']);
            $this->assertSame((string) $sportId, $select->fetchColumn());
            $select->execute([0, 'MAINSPORT']);
            $this->assertSame('987654', $select->fetchColumn());
            $select->execute([0, 'RUNNINGSPORT']);
            $this->assertSame('987654', $select->fetchColumn());
            $select->execute([1, 'RUNNINGSPORT']);
            $this->assertFalse($select->fetchColumn());
        } finally {
            $accountId->setValue($this->DB, $previousAccountId);
            $addsAccountId->setValue($this->DB, $previousAddsAccountId);
            unlink($filename);
        }
    }

    public function testInserts(): void
    {
        $insertSport = $this->DB->prepare('INSERT INTO `runalyze_sport` (`name`, `accountid`) VALUES (?, ?)');
        $insertSport->execute(['ID-Increaser 1', $this->AccountID]);
        $insertSport->execute(['ID-Increaser 2', $this->AccountID]);
        $insertSport->execute(['Testsport', $this->AccountID]);

        $sportId = $this->DB->lastInsertId();
        $insertType = $this->DB->prepare('INSERT INTO `runalyze_type` (`name`, `sportid`, `accountid`) VALUES (?, ?, ?)');
        $insertType->execute(['ID-Increaser 1', $sportId, $this->AccountID]);
        $insertType->execute(['ID-Increaser 2', $sportId, $this->AccountID]);
        $insertType->execute(['Testtype', $sportId, $this->AccountID]);

        $typeId = $this->DB->lastInsertId();

        // Act
        $Importer = new JsonImporter($this->Base . 'default-insert.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator());
        $Importer->importData();

        // Check nothing changed
        $this->assertEquals($sportId, $this->DB->query('SELECT `id` FROM `runalyze_sport` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Testsport"')->fetchColumn());
        $this->assertEquals($typeId, $this->DB->query('SELECT `id` FROM `runalyze_type` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Testtype"')->fetchColumn());

        // Check existing/new
        $newSportId = $this->DB->query('SELECT `id` FROM `runalyze_sport` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Newsport"')->fetchColumn();
        $newTypeId = $this->DB->query('SELECT `id` FROM `runalyze_type` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Newtype"')->fetchColumn();
        $newTypesSportId = $this->DB->query('SELECT `sportid` FROM `runalyze_type` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Newtype"')->fetchColumn();

        $this->assertNotFalse($newSportId, 'Newsport was not imported.');
        $this->assertNotFalse($newTypeId, 'Newtype was not imported.');
        $this->assertEquals($newSportId, $newTypesSportId, 'Newtype must reference the remapped ID of Newsport.');

        // Check inserts
        $this->assertEquals(
            [1234567890, 70, 45, 205],
            $this->DB->query('SELECT `time`, `weight`, `pulse_rest`, `pulse_max` FROM `runalyze_user` WHERE `accountid`=' . $this->AccountID . ' AND `time`="1234567890" LIMIT 1')->fetch(\PDO::FETCH_NUM)
        );
        $this->assertEquals(
            [1234567890, $sportId, $typeId, 900],
            $this->DB->query('SELECT `time`, `sportid`, `typeid`, `s` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-1" LIMIT 1')->fetch(\PDO::FETCH_NUM)
        );
        $this->assertEquals(
            [1234567890, $newSportId, $newTypeId, 1500],
            $this->DB->query('SELECT `time`, `sportid`, `typeid`, `s` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-RACE" LIMIT 1')->fetch(\PDO::FETCH_NUM)
        );

        $competitionId = $this->DB->query('SELECT `id` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-RACE" LIMIT 1')->fetchColumn();

        $this->assertEquals(
            [10.00, 2400],
            $this->DB->query('SELECT `official_distance`, `official_time` FROM `runalyze_raceresult` WHERE `activity_id`=' . $competitionId . ' LIMIT 1')->fetch(\PDO::FETCH_NUM)
        );
    }

    public function testWithEquipment(): void
    {
        $Importer = new JsonImporter($this->Base . 'with-equipment.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator());
        $Importer->importData();

        $SportA = $this->DB->query('SELECT `id` FROM `runalyze_sport` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Sport A"')->fetchColumn();
        $SportB = $this->DB->query('SELECT `id` FROM `runalyze_sport` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Sport B"')->fetchColumn();

        $TypeA = $this->DB->query('SELECT `id` FROM `runalyze_equipment_type` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Typ A"')->fetchColumn();
        $TypeAB = $this->DB->query('SELECT `id` FROM `runalyze_equipment_type` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Typ AB"')->fetchColumn();

        $Activity1 = $this->DB->query('SELECT `id` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-1"')->fetchColumn();
        $Activity2 = $this->DB->query('SELECT `id` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-2"')->fetchColumn();
        $Activity3 = $this->DB->query('SELECT `id` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-3"')->fetchColumn();

        $EquipmentA1 = $this->DB->query('SELECT `id` FROM `runalyze_equipment` WHERE `accountid`=' . $this->AccountID . ' AND `name`="A1"')->fetchColumn();
        $EquipmentAB1 = $this->DB->query('SELECT `id` FROM `runalyze_equipment` WHERE `accountid`=' . $this->AccountID . ' AND `name`="AB1"')->fetchColumn();
        $EquipmentAB2 = $this->DB->query('SELECT `id` FROM `runalyze_equipment` WHERE `accountid`=' . $this->AccountID . ' AND `name`="AB2"')->fetchColumn();

        $TagA = $this->DB->query('SELECT `id` FROM `runalyze_tag` WHERE `accountid`=' . $this->AccountID . ' AND `tag`="TagA"')->fetchColumn();
        $TagB = $this->DB->query('SELECT `id` FROM `runalyze_tag` WHERE `accountid`=' . $this->AccountID . ' AND `tag`="TagB"')->fetchColumn();

        $this->assertEquals([
            [$SportA, $TypeA],
            [$SportA, $TypeAB],
            [$SportB, $TypeAB],
        ], $this->DB->query('SELECT `sportid`, `equipment_typeid` FROM `runalyze_equipment_sport`')
            ->fetchAll(\PDO::FETCH_NUM));

        $this->assertEquals($TypeA, $this->DB->query('SELECT `typeid` FROM `runalyze_equipment` WHERE `accountid`=' . $this->AccountID . ' AND `name`="A1"')->fetchColumn());
        $this->assertEquals($TypeAB, $this->DB->query('SELECT `typeid` FROM `runalyze_equipment` WHERE `accountid`=' . $this->AccountID . ' AND `name`="AB1"')->fetchColumn());
        $this->assertEquals($TypeAB, $this->DB->query('SELECT `typeid` FROM `runalyze_equipment` WHERE `accountid`=' . $this->AccountID . ' AND `name`="AB2"')->fetchColumn());

        $this->assertEquals([$EquipmentA1], $this->DB->query('SELECT `equipmentid` FROM `runalyze_activity_equipment` WHERE `activityid`=' . $Activity1)->fetchAll(\PDO::FETCH_COLUMN));
        $this->assertEquals([$EquipmentA1, $EquipmentAB1, $EquipmentAB2], $this->DB->query('SELECT `equipmentid` FROM `runalyze_activity_equipment` WHERE `activityid`=' . $Activity2)->fetchAll(\PDO::FETCH_COLUMN));
        $this->assertEquals([$EquipmentAB1], $this->DB->query('SELECT `equipmentid` FROM `runalyze_activity_equipment` WHERE `activityid`=' . $Activity3)->fetchAll(\PDO::FETCH_COLUMN));

        $this->assertEquals([$TagA], $this->DB->query('SELECT `tagid` FROM `runalyze_activity_tag` WHERE `activityid`=' . $Activity1)->fetchAll(\PDO::FETCH_COLUMN));
        $this->assertEquals([$TagA, $TagB], $this->DB->query('SELECT `tagid` FROM `runalyze_activity_tag` WHERE `activityid`=' . $Activity2)->fetchAll(\PDO::FETCH_COLUMN));
        $this->assertEquals([$TagB], $this->DB->query('SELECT `tagid` FROM `runalyze_activity_tag` WHERE `activityid`=' . $Activity3)->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testWithExistingEquipmentAndTags(): void
    {
        $this->DB->exec('INSERT INTO `runalyze_sport` (`name`, `accountid`) VALUES("Sport A", ' . $this->AccountID . ')');
        $ExistingSportA = $this->DB->lastInsertId();
        $this->DB->exec('INSERT INTO `runalyze_equipment_type` (`name`, `accountid`) VALUES("Typ A", ' . $this->AccountID . ')');
        $ExistingTypeA = $this->DB->lastInsertId();
        $this->DB->exec('INSERT INTO `runalyze_equipment_type` (`name`, `accountid`) VALUES("Typ AB", ' . $this->AccountID . ')');
        $ExistingTypeAB = $this->DB->lastInsertId();
        $this->DB->exec('INSERT INTO `runalyze_equipment_sport` (`sportid`, `equipment_typeid`) VALUES(' . $ExistingSportA . ', ' . $ExistingTypeA . ')');
        $this->DB->exec('INSERT INTO `runalyze_tag` (`tag`, `accountid`) VALUES("Tag A", ' . $this->AccountID . ')');

        $ExistingTagA = $this->DB->lastInsertId();

        $Importer = new JsonImporter($this->Base . 'with-equipment.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator());
        $Importer->importData();

        $SportA = $this->DB->query('SELECT `id` FROM `runalyze_sport` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Sport A"')->fetchColumn();
        $SportB = $this->DB->query('SELECT `id` FROM `runalyze_sport` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Sport B"')->fetchColumn();
        $this->assertEquals($ExistingSportA, $SportA);

        $TypeA = $this->DB->query('SELECT `id` FROM `runalyze_equipment_type` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Typ A"')->fetchColumn();
        $TypeAB = $this->DB->query('SELECT `id` FROM `runalyze_equipment_type` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Typ AB"')->fetchColumn();
        $this->assertEquals($ExistingTypeA, $TypeA);
        $this->assertEquals($ExistingTypeAB, $TypeAB);

        $TagA = $this->DB->query('SELECT `id` FROM `runalyze_tag` WHERE `accountid`=' . $this->AccountID . ' AND `tag`="Tag A"')->fetchColumn();
        $this->DB->query('SELECT `id` FROM `runalyze_tag` WHERE `accountid`=' . $this->AccountID . ' AND `tag`="Tag B"')->fetchColumn();
        $this->assertEquals($ExistingTagA, $TagA);

        $this->assertEquals([
            [$SportA, $TypeA],
            [$SportA, $TypeAB],
            [$SportB, $TypeAB],
        ], $this->DB->query('SELECT `sportid`, `equipment_typeid` FROM `runalyze_equipment_sport`')
            ->fetchAll(\PDO::FETCH_NUM));
    }

    public function testWithExistingInternalSport(): void
    {
        $this->DB->exec('INSERT INTO `runalyze_sport` (`name`, `accountid`, `internal_sport_id`) VALUES("Foobar", ' . $this->AccountID . ', 1)');
        $foobarSportId = $this->DB->lastInsertId();

        $importer = new JsonImporter($this->Base . 'with-equipment.json.gz', $this->DB, $this->AccountID, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator());
        $importer->importData();

        $notInsertedSportId = $this->DB->query('SELECT `id` FROM `runalyze_sport` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Sport A"')->fetchColumn();
        $newSportId = $this->DB->query('SELECT `id` FROM `runalyze_sport` WHERE `accountid`=' . $this->AccountID . ' AND `name`="Sport B"')->fetchColumn();
        $this->assertFalse($notInsertedSportId);

        $sportOfActivity1 = $this->DB->query('SELECT `sportid` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-1"')->fetchColumn();
        $sportOfActivity2 = $this->DB->query('SELECT `sportid` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-2"')->fetchColumn();
        $sportOfActivity3 = $this->DB->query('SELECT `sportid` FROM `runalyze_training` WHERE `accountid`=' . $this->AccountID . ' AND `title`="UNITTEST-3"')->fetchColumn();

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
        $this->DB->exec('INSERT INTO `runalyze_equipment_type` (`accountid`,`name`) VALUES(0, "")');
        $FirstEquipmentType = $this->DB->lastInsertId();
        $this->DB->exec('INSERT INTO `runalyze_equipment` (`accountid`,`typeid`,`name`,`notes`) VALUES(0, ' . $FirstEquipmentType . ', "", "")');
        $FirstEquipment = $this->DB->lastInsertId();
        $this->DB->exec('INSERT INTO `runalyze_route` (`accountid`) VALUES(0)');
        $FirstRoute = $this->DB->lastInsertId();
        $this->DB->exec('INSERT INTO `runalyze_training` (`accountid`,`routeid`, `time`, `sportid`, `s`) VALUES(0, ' . $FirstRoute . ', 1477839906, ' . Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport() . ', 2)');
        $FirstTraining = $this->DB->lastInsertId();
        $this->DB->exec('INSERT INTO `runalyze_trackdata` (`accountid`,`activityid`) VALUES(0, ' . $FirstTraining . ')');
        $this->DB->exec('INSERT INTO `runalyze_swimdata` (`accountid`,`activityid`) VALUES(0, ' . $FirstTraining . ')');
        $this->DB->exec('INSERT INTO `runalyze_hrv` (`accountid`,`activityid`) VALUES(0, ' . $FirstTraining . ')');
        $this->DB->exec('INSERT INTO `runalyze_activity_equipment` (`activityid`,`equipmentid`) VALUES(' . $FirstTraining . ', ' . $FirstEquipment . ')');
        $this->DB->exec('INSERT INTO `runalyze_tag` (`accountid`,`tag`) VALUES(0, "")');

        $FirstTag = $this->DB->lastInsertId();
        $this->DB->exec('INSERT INTO `runalyze_activity_tag` (`activityid`,`tagid`) VALUES(' . $FirstTraining . ', ' . $FirstTag . ')');

        // Data of account 1
        $this->DB->exec('INSERT INTO `runalyze_equipment_type` (`accountid`,`name`) VALUES(1, "")');

        $SecondEquipmentType = $this->DB->lastInsertId();
        $this->DB->exec('INSERT INTO `runalyze_equipment` (`accountid`,`typeid`,`name`,`notes`) VALUES(1, ' . $SecondEquipmentType . ', "", "")');
        $SecondEquipment = $this->DB->lastInsertId();
        $this->DB->exec('INSERT INTO `runalyze_route` (`accountid`) VALUES(1)');
        $SecondRoute = $this->DB->lastInsertId();
        $this->DB->exec('INSERT INTO `runalyze_training` (`accountid`,`routeid`, `time`, `sportid`, `s`) VALUES(1, ' . $SecondRoute . ', 1477839906, ' . Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport() . ', 2)');
        $SecondTraining = $this->DB->lastInsertId();
        $this->DB->exec('INSERT INTO `runalyze_trackdata` (`accountid`,`activityid`) VALUES(1, ' . $SecondTraining . ')');
        $this->DB->exec('INSERT INTO `runalyze_swimdata` (`accountid`,`activityid`) VALUES(1, ' . $SecondTraining . ')');
        $this->DB->exec('INSERT INTO `runalyze_hrv` (`accountid`,`activityid`) VALUES(1, ' . $SecondTraining . ')');
        $this->DB->exec('INSERT INTO `runalyze_activity_equipment` (`activityid`,`equipmentid`) VALUES(' . $SecondTraining . ', ' . $SecondEquipment . ')');
        $this->DB->exec('INSERT INTO `runalyze_tag` (`accountid`,`tag`) VALUES(1, "")');

        $SecondTag = $this->DB->lastInsertId();
        $this->DB->exec('INSERT INTO `runalyze_activity_tag` (`activityid`,`tagid`) VALUES(' . $SecondTraining . ', ' . $SecondTag . ')');

        $Importer = new JsonImporter($this->Base . 'default-empty.json.gz', $this->DB, 0, $this->Prefix, new \Runalyze\Tests\Fake\FakeTranslator());
        $Importer->deleteOldActivities();

        $this->assertEquals(0, $this->DB->query('SELECT COUNT(*) FROM `runalyze_route` WHERE `accountid`=0')->fetchColumn());
        $this->assertEquals(0, $this->DB->query('SELECT COUNT(*) FROM `runalyze_training` WHERE `accountid`=0')->fetchColumn());
        $this->assertEquals(0, $this->DB->query('SELECT COUNT(*) FROM `runalyze_trackdata` WHERE `accountid`=0')->fetchColumn());
        $this->assertEquals(0, $this->DB->query('SELECT COUNT(*) FROM `runalyze_swimdata` WHERE `accountid`=0')->fetchColumn());
        $this->assertEquals(0, $this->DB->query('SELECT COUNT(*) FROM `runalyze_hrv` WHERE `accountid`=0')->fetchColumn());
        $this->assertEquals(0, $this->DB->query('SELECT COUNT(*) FROM `runalyze_activity_equipment` WHERE `equipmentid`=' . $FirstEquipment)->fetchColumn());
        $this->assertEquals(0, $this->DB->query('SELECT COUNT(*) FROM `runalyze_activity_tag` WHERE `tagid`=' . $FirstTag)->fetchColumn());

        $this->assertEquals(1, $this->DB->query('SELECT COUNT(*) FROM `runalyze_route` WHERE `accountid`=1')->fetchColumn());
        $this->assertEquals(1, $this->DB->query('SELECT COUNT(*) FROM `runalyze_training` WHERE `accountid`=1')->fetchColumn());
        $this->assertEquals(1, $this->DB->query('SELECT COUNT(*) FROM `runalyze_trackdata` WHERE `accountid`=1')->fetchColumn());
        $this->assertEquals(1, $this->DB->query('SELECT COUNT(*) FROM `runalyze_swimdata` WHERE `accountid`=1')->fetchColumn());
        $this->assertEquals(1, $this->DB->query('SELECT COUNT(*) FROM `runalyze_hrv` WHERE `accountid`=1')->fetchColumn());
        $this->assertEquals(1, $this->DB->query('SELECT COUNT(*) FROM `runalyze_activity_equipment` WHERE `equipmentid`=' . $SecondEquipment)->fetchColumn());
        $this->assertEquals(1, $this->DB->query('SELECT COUNT(*) FROM `runalyze_activity_tag` WHERE `tagid`=' . $SecondTag)->fetchColumn());
    }
}
