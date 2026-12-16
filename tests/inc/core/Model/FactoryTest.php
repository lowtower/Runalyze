<?php

declare(strict_types=1);

namespace Runalyze\Model;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Dataset\LegacyMetadataCache;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use Runalyze\Dataset\Context;
use Runalyze\Parameter\Application\DatabaseOrder;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyAccountFixture;
use Runalyze\Tests\Fake\LegacyFactoryActivityDataProvider;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class FactoryTest extends TestCase
{
    protected Factory $object;

    protected int $accountID;

    protected \PDOforRunalyze $DB;

    protected function setUp(): void
    {
        $this->DB = \DB::getInstance();
        $this->truncateTables();
        \Cache::clean();

        $this->accountID = random_int(2, 100);
        $this->DB->exec('INSERT INTO `runalyze_account` (`id`, `username`, `mail`) VALUES(' . $this->accountID . ', "ModelFactoryTest", "model@factory.test")');
        $this->object = new Factory($this->accountID);
        $this->object->clearCache();
    }

    protected function tearDown(): void
    {
        $this->object->clearCache();

        $this->truncateTables();
        \Cache::clean();
    }

    private function truncateTables(): void
    {
        $this->DB->stopAddingAccountID();
        $tables = [
            'runalyze_account',
            'runalyze_training',
            'runalyze_trackdata',
            'runalyze_swimdata',
            'runalyze_route',
            'runalyze_hrv',
            'runalyze_type',
            'runalyze_sport',
            'runalyze_activity_equipment',
            'runalyze_activity_tag',
            'runalyze_equipment_to_sport',
            'runalyze_equipment_sport',
            'runalyze_equipment',
            'runalyze_equipment_type',
            'runalyze_tag',
        ];
        foreach ($tables as $table) {
            $query = "DELETE FROM `{$table}`";
            if ($table === 'runalyze_account') {
                $query .= ' WHERE `username`="ModelFactoryTest"';
            }

            $this->DB->exec($query);
            $this->DB->exec("ALTER TABLE `{$table}` AUTO_INCREMENT = 1");
        }

        $this->DB->startAddingAccountID();
    }

    public function testThatNothingIsThere(): void
    {
        $this->assertTrue($this->object->activity(1)->isEmpty());
        $this->assertTrue($this->object->trackdata(1)->isEmpty());
        $this->assertTrue($this->object->swimdata(1)->isEmpty());
        $this->assertTrue($this->object->route(1)->isEmpty());
        $this->assertTrue($this->object->hrv(1)->isEmpty());
        $this->assertTrue($this->object->type(1)->isEmpty());
        $this->assertTrue($this->object->sport(1)->isEmpty());
        $this->assertTrue($this->object->equipment(1)->isEmpty());
        $this->assertTrue($this->object->tag(1)->isEmpty());
    }

    public function testLegacyPresentationProviderPreservesMissingEntities(): void
    {
        $provider = new LegacyFactoryActivityDataProvider($this->accountID, new FakeTranslator());

        $this->assertSame($this->accountID, $provider->accountId());
        $this->assertTrue($provider->route(1)->isEmpty());
        $this->assertTrue($provider->type(1)->isEmpty());
        $this->assertTrue($provider->equipmentType(1)->isEmpty());
    }

    public function testPersistentCacheUsesTheFactoryAccountInsteadOfTheSessionAccount(): void
    {
        $cache = new LegacyCache(LegacyCache::PATH);
        $this->DB->exec('INSERT INTO `runalyze_sport` (`id`, `name`, `accountid`) VALUES(1, "Sport A", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_training` (`id`, `sportid`, `accountid`, `distance`, `time`, `s`) VALUES(1, 1, ' . $this->accountID . ', 10, 1477843525, 3600)');

        $factory = new Factory($this->accountID, legacyCache: $cache);

        $cache->set('training1', [], 3600, 1);

        try {
            LegacyAccountFixture::runWithId(1, function () use ($factory, $cache): void {
                $this->assertFalse($factory->activity(1)->isEmpty());
                $this->assertIsArray($cache->get('training1', $this->accountID));
                $this->assertSame([], $cache->get('training1', 1));

                $this->DB->exec('UPDATE `runalyze_training` SET `distance`=20 WHERE `id`=1 AND `accountid`=' . $this->accountID);
                $this->assertEqualsWithDelta(10.0, $factory->activity(1)->distance(), PHP_FLOAT_EPSILON);

                $factory->clearCache('training', 1);

                $this->assertNull($cache->get('training1', $this->accountID));
                $this->assertSame([], $cache->get('training1', 1));
                $this->assertEqualsWithDelta(20.0, $factory->activity(1)->distance(), PHP_FLOAT_EPSILON);
            });
        } finally {
            $cache->delete('training1', $this->accountID);
            $cache->delete('training1', 1);
        }
    }

    public function testFactoryWithoutExplicitAccountBypassesPersistentCache(): void
    {
        $cache = $this->createMock(LegacyCache::class);
        $cache->expects($this->never())->method('get');
        $cache->expects($this->never())->method('set');

        $factory = new Factory(legacyCache: $cache);

        $this->assertTrue($factory->activity(1)->isEmpty());
    }

    public function testStaticCacheForSport(): void
    {
        $this->DB->exec('INSERT INTO `runalyze_sport` (`id`, `name`, `accountid`) VALUES(1, "Test A", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_sport` (`id`, `name`, `accountid`) VALUES(2, "Test B", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_sport` (`id`, `name`, `accountid`) VALUES(3, "Test C", ' . $this->accountID . ')');

        $this->assertSame('Test A', $this->object->sport(1)->name());

        $this->DB->stopAddingAccountID();
        $this->DB->exec('DELETE FROM `runalyze_sport` WHERE `id`=2');
        $this->DB->startAddingAccountID();
        $this->assertSame('Test B', $this->object->sport(2)->name());

        $this->object->clearCache('sport');
        $this->assertTrue($this->object->sport(2)->isEmpty());
        $this->assertSame('Test C', $this->object->sport(3)->name());
    }

    public function testDatasetFactoryUsesExplicitOrderingEvenWhenTheAccountCacheWasPrimed(): void
    {
        $this->DB->exec('INSERT INTO `runalyze_sport` (`id`, `name`, `accountid`) VALUES(1, "Beta", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_sport` (`id`, `name`, `accountid`) VALUES(2, "Zulu", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_sport` (`id`, `name`, `accountid`) VALUES(3, "Alpha", ' . $this->accountID . ')');

        $translator = new FakeTranslator();
        $ascending = new RunalyzeConfigurationList($translator, [
            'activity-form.TRAINING_SORT_SPORTS' => DatabaseOrder::ASC,
        ]);
        $descending = new RunalyzeConfigurationList($translator, [
            'activity-form.TRAINING_SORT_SPORTS' => DatabaseOrder::DESC,
        ]);
        $first = new Factory($this->accountID, $translator, configuration: $ascending);
        $context = new Context([
            Activity\Entity::DISTANCE => 2.0,
        ], $this->accountID, translator: $translator, configuration: $descending);
        $second = $context->factory();

        $this->assertEquals([$first->sport(1), $first->sport(2), $first->sport(3)], $first->allSports());
        $this->assertEquals([$second->sport(3), $second->sport(2), $second->sport(1)], $second->allSports());
        $this->assertEquals([$first->sport(1), $first->sport(2), $first->sport(3)], $first->allSports());

        $descending->set('activity-form.TRAINING_SORT_SPORTS', DatabaseOrder::ALPHA);

        $this->assertEquals([$second->sport(3), $second->sport(1), $second->sport(2)], $second->allSports());

        LegacyMetadataCache::shared()->clearAccount('sport', $this->accountID);

        $this->assertEquals([$second->sport(3), $second->sport(1), $second->sport(2)], $second->allSports());
    }

    public function testTags(): void
    {
        $this->DB->exec('INSERT INTO `runalyze_sport` (`id`, `name`, `accountid`) VALUES(1, "Sport A", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_tag` (`id`, `tag`, `accountid`) VALUES(1, "Tag A1", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_tag` (`id`, `tag`, `accountid`) VALUES(2, "Tag A2", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_tag` (`id`, `tag`, `accountid`) VALUES(3, "Tag B", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_tag` (`id`, `tag`, `accountid`) VALUES(4, "Tag C", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_training` (`id`, `sportid`, `accountid`, `time`, `s`) VALUES(1, 1, ' . $this->accountID . ', 1477843525, 2)');
        $this->DB->exec('INSERT INTO `runalyze_training` (`id`, `sportid`, `accountid`, `time`, `s`) VALUES(2, 1, ' . $this->accountID . ', 1477843525, 2)');
        $this->DB->exec('INSERT INTO `runalyze_training` (`id`, `sportid`, `accountid`, `time`, `s`) VALUES(3, 1, ' . $this->accountID . ', 1477843525, 2)');
        $this->DB->exec('INSERT INTO `runalyze_activity_tag` (`activityid`, `tagid`) VALUES(1, 1)');
        $this->DB->exec('INSERT INTO `runalyze_activity_tag` (`activityid`, `tagid`) VALUES(1, 2)');
        $this->DB->exec('INSERT INTO `runalyze_activity_tag` (`activityid`, `tagid`) VALUES(2, 3)');
        $this->DB->exec('INSERT INTO `runalyze_activity_tag` (`activityid`, `tagid`) VALUES(3, 4)');

        $this->assertEquals([1, 2], $this->object->tagForActivity(1, true));
        $this->assertEquals([
            $this->object->tag(1), $this->object->tag(2),
        ], $this->object->tagForActivity(1));

        $this->assertEquals([3], $this->object->tagForActivity(2, true));
        $this->assertEquals([
            $this->object->tag(3),
        ], $this->object->tagForActivity(2));

        $this->assertEquals([4], $this->object->tagForActivity(3, true));
        $this->assertEquals([
            $this->object->tag(4),
        ], $this->object->tagForActivity(3));

        $this->assertEquals([
            $this->object->tag(1), $this->object->tag(2), $this->object->tag(3), $this->object->tag(4),
        ], $this->object->allTags());
    }

    public function testEquipment(): void
    {
        $this->DB->exec('INSERT INTO `runalyze_sport` (`id`, `name`, `accountid`) VALUES(1, "Sport A", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_sport` (`id`, `name`, `accountid`) VALUES(2, "Sport B", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_sport` (`id`, `name`, `accountid`) VALUES(3, "Sport C", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_equipment_type` (`id`, `name`, `accountid`) VALUES(1, "Equipment Type AB", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_equipment_type` (`id`, `name`, `accountid`) VALUES(2, "Equipment Type C", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_equipment_sport` (`sportid`, `equipment_typeid`) VALUES(1, 1)');
        $this->DB->exec('INSERT INTO `runalyze_equipment_sport` (`sportid`, `equipment_typeid`) VALUES(2, 1)');
        $this->DB->exec('INSERT INTO `runalyze_equipment_sport` (`sportid`, `equipment_typeid`) VALUES(3, 2)');
        $this->DB->exec('INSERT INTO `runalyze_equipment` (`id`, `name`, `typeid`, `notes`, `accountid`) VALUES(1, "Equipment A1", 1, "", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_equipment` (`id`, `name`, `typeid`, `notes`, `accountid`) VALUES(2, "Equipment A2", 1, "", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_equipment` (`id`, `name`, `typeid`, `notes`, `accountid`) VALUES(3, "Equipment B", 1, "", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_equipment` (`id`, `name`, `typeid`, `notes`, `accountid`) VALUES(4, "Equipment C", 2, "", ' . $this->accountID . ')');
        $this->DB->exec('INSERT INTO `runalyze_training` (`id`, `sportid`, `accountid`, `time`, `s`) VALUES(1, 1, ' . $this->accountID . ', 1477843525, 2)');
        $this->DB->exec('INSERT INTO `runalyze_training` (`id`, `sportid`, `accountid`, `time`, `s`) VALUES(2, 2, ' . $this->accountID . ', 1477843525, 2)');
        $this->DB->exec('INSERT INTO `runalyze_training` (`id`, `sportid`, `accountid`, `time`, `s`) VALUES(3, 3, ' . $this->accountID . ', 1477843525, 2)');
        $this->DB->exec('INSERT INTO `runalyze_activity_equipment` (`activityid`, `equipmentid`) VALUES(1, 1)');
        $this->DB->exec('INSERT INTO `runalyze_activity_equipment` (`activityid`, `equipmentid`) VALUES(1, 2)');
        $this->DB->exec('INSERT INTO `runalyze_activity_equipment` (`activityid`, `equipmentid`) VALUES(2, 3)');
        $this->DB->exec('INSERT INTO `runalyze_activity_equipment` (`activityid`, `equipmentid`) VALUES(3, 4)');

        $this->assertEquals([1, 2], $this->object->equipmentForActivity(1, true));
        $this->assertEquals([
            $this->object->equipment(1), $this->object->equipment(2),
        ], $this->object->equipmentForActivity(1));

        $this->assertEquals([3], $this->object->equipmentForActivity(2, true));
        $this->assertEquals([
            $this->object->equipment(3),
        ], $this->object->equipmentForActivity(2));

        $this->assertEquals([4], $this->object->equipmentForActivity(3, true));
        $this->assertEquals([
            $this->object->equipment(4),
        ], $this->object->equipmentForActivity(3));

        $this->assertEquals([], $this->object->allTypes());

        $provider = new LegacyFactoryActivityDataProvider($this->accountID, new FakeTranslator());

        $this->assertSame('Equipment Type AB', $provider->equipmentType(1)->name());
        $this->assertSame('Equipment Type C', $provider->equipmentType(2)->name());

        $this->assertEquals([
            $this->object->sport(1), $this->object->sport(2), $this->object->sport(3),
        ], $this->object->allSports());
    }
}
