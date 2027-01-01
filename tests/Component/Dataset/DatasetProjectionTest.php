<?php

declare(strict_types=1);

namespace App\Tests\Component\Dataset;

use App\Component\Dataset\DatasetConfiguration;
use App\Component\Dataset\DatasetKey;
use App\Component\Dataset\DatasetProjection;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class DatasetProjectionTest extends TestCase
{
    public function testProjectsBothVO2maxValuesWithoutGlobalConfiguration(): void
    {
        $translator = new FakeTranslator();
        $configuration = DatasetConfiguration::fromRows([
            [
                'keyid' => DatasetKey::VO2maxIcon->value,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
            [
                'keyid' => DatasetKey::VO2maxValue->value,
                'active' => 0,
                'style' => '',
                'privacy' => 1,
            ],
            [
                'keyid' => DatasetKey::Distance->value,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
        ], $translator);
        $projection = new DatasetProjection($configuration, $translator, 'custom_');
        $projection->setAdditionalColumns(['distance', 'is_public']);

        $this->assertSame('`t`.`sportid`, `t`.`time`, `t`.`use_vo2max`, `t`.`is_track`, `t`.`typeid`, `t`.`distance`, `t`.`is_public`, `t`.`vo2max`, `t`.`vo2max_with_elevation`', $projection->queryToSelectActiveKeys());
        $this->assertSame($projection->queryToSelectActiveKeys(), $projection->queryToSelectAllKeys());
        $this->assertSame('', $projection->queryToGroupByActivity());
    }

    public function testBothActiveVO2maxKeysDoNotDuplicateProjectedColumns(): void
    {
        $translator = new FakeTranslator();
        $configuration = DatasetConfiguration::fromRows([
            [
                'keyid' => DatasetKey::VO2maxIcon->value,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
            [
                'keyid' => DatasetKey::VO2maxValue->value,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
        ], $translator);
        $projection = new DatasetProjection($configuration, $translator, 'custom_');

        $this->assertSame(1, substr_count($projection->queryToSelectActiveKeys(), '`t`.`vo2max`'));
        $this->assertSame(1, substr_count($projection->queryToSelectActiveKeys(), '`t`.`vo2max_with_elevation`'));
    }

    public function testWeatherSourceIsProjectedOnlyForSelectedWeatherColumns(): void
    {
        $translator = new FakeTranslator();
        $configuration = DatasetConfiguration::fromRows([
            [
                'keyid' => DatasetKey::Temperature->value,
                'active' => 0,
                'style' => '',
                'privacy' => 1,
            ],
            [
                'keyid' => DatasetKey::Wind->value,
                'active' => 0,
                'style' => '',
                'privacy' => 1,
            ],
            [
                'keyid' => DatasetKey::Distance->value,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
        ], $translator);
        $projection = new DatasetProjection($configuration, $translator, 'custom_');
        $this->assertStringNotContainsString('weather_source', $projection->queryToSelectActiveKeys());
        $this->assertSame(1, substr_count($projection->queryToSelectAllKeys(), '`t`.`weather_source`'));

        $rows = array_map(static fn (DatasetKey $key): array => [
            'keyid' => $key->value,
            'active' => 1,
            'style' => '',
            'privacy' => 1,
        ], [DatasetKey::Temperature, DatasetKey::Wind, DatasetKey::Distance]);
        $projection = new DatasetProjection(DatasetConfiguration::fromRows($rows, $translator), $translator, 'custom_');
        $this->assertSame(1, substr_count($projection->queryToSelectActiveKeys(), '`t`.`weather_source`'));
        $this->assertSame(1, substr_count($projection->queryToSelectActiveKeys(), '`t`.`s`'));
    }

    public function testJoinsAreUniqueAndUseTheExplicitPrefix(): void
    {
        $translator = new FakeTranslator();
        $configuration = DatasetConfiguration::fromRows([
            [
                'keyid' => DatasetKey::CompleteEquipment->value,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
            [
                'keyid' => DatasetKey::MainEquipment->value,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
            [
                'keyid' => DatasetKey::Tags->value,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
            [
                'keyid' => DatasetKey::Route->value,
                'active' => 0,
                'style' => '',
                'privacy' => 1,
            ],
            [
                'keyid' => DatasetKey::RaceResult->value,
                'active' => 0,
                'style' => '',
                'privacy' => 1,
            ],
        ], $translator);
        $projection = new DatasetProjection($configuration, $translator, 'custom_');

        $projection->queryToSelectActiveKeys();
        $this->assertSame(1, substr_count($projection->queryToJoinTables(), '`custom_activity_equipment`'));
        $this->assertStringContainsString('`custom_activity_tag`', $projection->queryToJoinTables());
        $this->assertStringNotContainsString('`custom_route`', $projection->queryToJoinTables());
        $this->assertStringContainsString('concat_equipment', $projection->queryToSelectJoinedFields());
        $this->assertStringContainsString('concat_tags', $projection->queryToSelectJoinedFields());
        $this->assertSame('GROUP BY `t`.`id`', $projection->queryToGroupByActivity());

        $projection->queryToSelectAllKeys();
        $this->assertStringContainsString('`custom_route`', $projection->queryToJoinTables());
        $this->assertStringContainsString('`custom_raceresult`', $projection->queryToJoinTables());

        $projection->resetJoins();
        $this->assertSame('', $projection->queryToJoinTables());
        $this->assertSame('', $projection->queryToSelectJoinedFields());
        $this->assertSame('', $projection->queryToGroupByActivity());
    }
}
