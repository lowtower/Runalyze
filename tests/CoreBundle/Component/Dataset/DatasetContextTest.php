<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset;

use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityDataview;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinker;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityTypeDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\EquipmentDetails;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityRoutePrivacy;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeekStart;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\AbstractEquipment;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\MainEquipment;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\Pace;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\RaceResult;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\Route as RouteKey;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfiguration;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetKey;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetMetadataProvider;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;
use Runalyze\Bundle\CoreBundle\Tests\Component\Activity\RendersTemplatesTrait;
use Runalyze\Tests\Fake\FakeTranslator;
use TypeError;

#[Group('default')]
final class DatasetContextTest extends TestCase
{
    use RendersTemplatesTrait;

    public function testThatAllStringMethodsWork(): void
    {
        $Context = $this->createContext([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 10, 30, 2015),
            ActivityDetails::TIME_IN_SECONDS => 3600,
            ActivityDetails::DISTANCE => 12.3,
            Pace::DURATION_SUM_WITH_DISTANCE_KEY => 42,
        ]);

        $translator = new FakeTranslator();
        $Configuration = DatasetConfiguration::fromRows([], $translator);

        foreach ($Configuration->allKeys() as $key) {
            $column = $key->column($translator);
            $this->assertStringNotContainsString('&lt;', $this->renderCell($column->contentFor($Context)), 'Escaped HTML for key ' . $key->name);
        }
    }

    public function testPerceivedExertionPreservesEmptyAndFormattedValues(): void
    {
        $key = DatasetKey::RPE->column(new FakeTranslator());
        $missing = $this->createContext([
            ActivityDetails::RPE => null,
        ]);
        $recorded = $this->createContext([
            ActivityDetails::RPE => 7,
        ]);

        $this->assertSame('', $this->renderCell($key->contentFor($missing)));
        $this->assertSame(7, $recorded->dataview()->rpe(true));
        $this->assertStringContainsString('class="rpe-icon"', $this->renderCell($key->contentFor($recorded)));
        $this->assertStringContainsString('>7</span>', $this->renderCell($key->exampleFor($recorded)));
    }

    public function testContextFromArrayWithoutSportAndType(): void
    {
        $Context = $this->createContext([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 10, 30, 2015),
            ActivityDetails::TIME_IN_SECONDS => 3600,
            ActivityDetails::DISTANCE => 12.3,
            'more-data' => 42,
        ]);

        $this->assertSame('30.10.2015', date('d.m.Y', $Context->activity()->timestamp()));
        $this->assertSame(3600, $Context->activity()->duration());
        $this->assertEqualsWithDelta(12.3, $Context->activity()->distance(), PHP_FLOAT_EPSILON);
        $this->assertEquals(42, $Context->data('more-data'));
        $this->assertFalse($Context->hasSport());
        $this->assertFalse($Context->hasType());
        $this->assertSame(ActivityDataview::class, $Context->dataview()::class);
        $this->assertSame('30.10.2015', $Context->dataview()->date());
        $this->assertSame(ActivityLinker::class, $Context->linker()::class);
        $this->assertSame('activity/' . $Context->activity()->id() . '/edit', $Context->linker()->editUrl());
    }

    public function testContextFromObject(): void
    {
        $Context = $this->createContext(new ActivityDetails([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 10, 30, 2015),
        ], new FakeTranslator()));

        $this->assertSame('30.10.2015', date('d.m.Y', $Context->activity()->timestamp()));
    }

    public function testUnknownData(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $Context = $this->createContext(new ActivityDetails([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 10, 30, 2015),
        ], new FakeTranslator()));

        $Context->data('non-existing-key');
    }

    public function testUnknownDataWithNull(): void
    {
        $Context = $this->createContext(new ActivityDetails([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 10, 30, 2015),
            'null-data' => null,
        ], new FakeTranslator()));

        $this->assertNull($Context->data('null-data', true));
    }

    public function testWrongConstructor(): void
    {
        $this->expectException(TypeError::class);
        // @phpstan-ignore argument.type (Intentionally invalid input to verify the constructor type contract.)
        new DatasetContext(0, new FakeTranslator(), $this->createStub(DatasetMetadataProvider::class));
    }

    public function testEmptyConstructorData(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->createContext([]);
    }

    public function testReplacingActivityRetainsAccountPresentationSettings(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            'activity-view.TRAINING_DECIMALS' => '2',
        ]);
        $context = $this->createContext([
            ActivityDetails::DISTANCE => 2.0,
        ], $configuration);

        $this->assertSame("1.24\u{A0}mi", $context->dataview()->distance());

        $context->setActivityData([
            ActivityDetails::DISTANCE => 4.0,
        ]);

        $this->assertSame("2.49\u{A0}mi", $context->dataview()->distance());
        $configuration->set('general.DISTANCE_UNIT_SYSTEM', 'metric');

        $this->assertStringEndsWith("\u{A0}km", $context->dataview()->distance());
        $this->assertEqualsWithDelta(4.0, $context->activity()->distance(), PHP_FLOAT_EPSILON);
    }

    public function testReplacingActivityRetainsAccountWeekStart(): void
    {
        $configuration = new RunalyzeConfigurationList(new FakeTranslator(), [
            'general.WEEK_START' => (string) WeekStart::SUNDAY,
        ]);
        $context = $this->createContext([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 1, 4, 2024),
        ], $configuration);

        $this->assertStringContainsString(
            '?start=' . gmmktime(0, 0, 0, 12, 31, 2023) . '&amp;end=' . gmmktime(23, 59, 59, 1, 6, 2024),
            $context->linker()->weekLink('Week')
        );

        $context->setActivityData([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 1, 11, 2024),
        ]);

        $this->assertStringContainsString(
            '?start=' . gmmktime(0, 0, 0, 1, 7, 2024) . '&amp;end=' . gmmktime(23, 59, 59, 1, 13, 2024),
            $context->linker()->weekLink('Week')
        );
    }

    public function testRaceResultExampleUsesAccountDistanceSettings(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            'activity-view.TRAINING_DECIMALS' => '2',
        ]);
        $context = $this->createContext([
            'id' => 1,
        ], $configuration);
        $key = new RaceResult($translator);

        $this->assertStringContainsString('6.21', $this->renderCell($key->exampleFor($context)));
        $this->assertStringContainsString('mi', $this->renderCell($key->exampleFor($context)));
        $configuration->set('general.DISTANCE_UNIT_SYSTEM', 'metric');
        $this->assertStringContainsString('km', $this->renderCell($key->exampleFor($context)));
    }

    public function testMainEquipmentLinksAreOnlyRenderedForPrivateDatasets(): void
    {
        $translator = new FakeTranslator();
        $metadata = $this->createStub(DatasetMetadataProvider::class);
        $metadata->method('equipment')->willReturn(new EquipmentDetails(name: 'Running shoes', typeId: 3));
        $sport = new SportDetails(mainEquipmentTypeId: 3);
        $data = [
            AbstractEquipment::CONCAT_EQUIPMENT_KEY => '12,12',
        ];
        $private = new DatasetContext($data, $translator, $metadata, summarySport: $sport);
        $shared = new DatasetContext($data, $translator, $metadata, summarySport: $sport, isShared: true);
        $key = new MainEquipment($translator);

        $this->assertSame(
            '<a data-size="big" class="window" href="my/search?get=true&amp;equipmentid=12">Running shoes</a>',
            $this->renderCell($key->contentFor($private))
        );
        $this->assertSame('Running shoes', $key->contentFor($shared));
    }

    public function testEmptyReplacementData(): void
    {
        $context = $this->createContext([
            ActivityDetails::DISTANCE => 2.0,
        ]);

        $this->expectException(InvalidArgumentException::class);
        $context->setActivityData([]);
    }

    public function testMissingSport(): void
    {
        $context = $this->createContext([
            ActivityDetails::DISTANCE => 2.0,
        ]);

        $this->expectException(LogicException::class);
        $context->sport();
    }

    public function testMissingType(): void
    {
        $context = $this->createContext([
            ActivityDetails::DISTANCE => 2.0,
        ]);

        $this->expectException(LogicException::class);
        $context->type();
    }

    public function testMetadataAndRunningStateAreUpdatedWhenActivityChanges(): void
    {
        $translator = new FakeTranslator();
        $sport = new SportDetails(internalSport: InternalSport::Running);
        $type = new ActivityTypeDetails();
        $metadata = $this->createStub(DatasetMetadataProvider::class);
        $metadata->method('sport')->willReturn($sport);
        $metadata->method('type')->willReturn($type);
        $context = new DatasetContext([
            ActivityDetails::SPORTID => 2,
            ActivityDetails::TYPEID => 3,
        ], $translator, $metadata);

        $this->assertSame($metadata, $context->metadata());
        $this->assertTrue($context->hasSport());
        $this->assertTrue($context->hasType());
        $this->assertTrue($context->isRunning());
        $this->assertSame($sport, $context->sport());
        $this->assertSame($type, $context->type());
        $context->setData('additional', 42);
        $this->assertTrue($context->hasData('additional'));
        $this->assertSame(42, $context->data('additional'));

        $context->setActivityData([
            ActivityDetails::DISTANCE => 2.0,
        ]);

        $this->assertFalse($context->hasSport());
        $this->assertFalse($context->hasType());
        $this->assertFalse($context->isRunning());
        $this->assertFalse($context->hasData('additional'));
    }

    public function testSettingNewActivityAfterConstructor(): void
    {
        $Context = $this->createContext(new ActivityDetails([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 10, 30, 2015),
        ], new FakeTranslator()));
        $Context->setActivityData([
            ActivityDetails::TIMESTAMP => mktime(12, 0, 0, 11, 11, 2015),
        ]);

        $this->assertSame('11.11.2015', date('d.m.Y', $Context->activity()->timestamp()));
    }

    #[DataProvider('routeNamePrivacy')]
    public function testRouteNamesFollowTheMapPrivacyInSharedLists(string $mapPrivacy, bool $isShared, string $expected): void
    {
        $translator = new FakeTranslator();
        $context = new DatasetContext([
            'id' => 1,
            RouteKey::ROUTE_NAME_KEY => 'Around the lake',
        ], $translator, $this->createStub(DatasetMetadataProvider::class), isShared: $isShared, configuration: new RunalyzeConfigurationList($translator, [
            'privacy.TRAINING_MAP_PUBLIC_MODE' => $mapPrivacy,
        ]));

        $this->assertSame($expected, new RouteKey($translator)->contentFor($context));
    }

    /**
     * @return iterable<string, array{string, bool, string}>
     */
    public static function routeNamePrivacy(): iterable
    {
        yield 'hidden map in shared list' => [ActivityRoutePrivacy::NEVER, true, ''];
        yield 'map of races only in shared list' => [ActivityRoutePrivacy::RACE, true, ''];
        yield 'visible map in shared list' => [ActivityRoutePrivacy::ALWAYS, true, 'Around the lake'];
        yield 'hidden map in own list' => [ActivityRoutePrivacy::NEVER, false, 'Around the lake'];
    }

    /**
     * @param array<string, mixed>|ActivityDetails $data
     */
    private function createContext(array|ActivityDetails $data, ?RunalyzeConfigurationList $configuration = null): DatasetContext
    {
        return new DatasetContext($data, new FakeTranslator(), $this->createStub(DatasetMetadataProvider::class), configuration: $configuration);
    }
}
