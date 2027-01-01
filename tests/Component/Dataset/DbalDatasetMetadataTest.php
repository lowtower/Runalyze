<?php

declare(strict_types=1);

namespace App\Tests\Component\Dataset;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Configuration\Parameter\DatabaseOrder;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Dataset\DatasetConfiguration;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\DatasetKey;
use App\Component\Dataset\DatasetMetadataProvider;
use App\Component\Dataset\DatasetTable;
use App\Component\Dataset\DbalDatasetMetadata;
use App\Component\Sport\SportDetails;
use App\Tests\Component\Activity\RendersTemplatesTrait;
use App\Tests\Fake\FakeTranslator;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('requiresSqlite')]
final class DbalDatasetMetadataTest extends TestCase
{
    use RendersTemplatesTrait;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $this->connection->executeStatement('CREATE TABLE custom_sport (id INTEGER, accountid INTEGER, name TEXT, img TEXT, main_equipmenttypeid INTEGER)');
        $this->connection->executeStatement('CREATE TABLE custom_type (id INTEGER, accountid INTEGER, abbr TEXT, quality_session INTEGER)');
        $this->connection->executeStatement('CREATE TABLE custom_equipment (id INTEGER, accountid INTEGER, name TEXT, typeid INTEGER)');
        $this->connection->executeStatement('CREATE TABLE custom_tag (id INTEGER, accountid INTEGER, tag TEXT)');
        $this->connection->executeStatement("INSERT INTO custom_sport VALUES (1, 10, 'Running', 'fa-running', 3), (2, 20, 'Foreign sport', 'fa-bike', 3)");
        $this->connection->executeStatement("INSERT INTO custom_type VALUES (3, 10, 'Race', 1), (4, 20, 'Foreign type', 0)");
        $this->connection->executeStatement("INSERT INTO custom_equipment VALUES (5, 10, 'Shoes', 3), (6, 20, 'Foreign equipment', 3)");
        $this->connection->executeStatement("INSERT INTO custom_tag VALUES (7, 10, 'Morning'), (8, 20, 'Foreign tag')");
    }

    protected function tearDown(): void
    {
        $this->connection->close();
    }

    public function testMetadataIsScopedToTheAccount(): void
    {
        $owner = new DbalDatasetMetadata($this->connection, 10, 'custom_');
        $viewer = new DbalDatasetMetadata($this->connection, 20, 'custom_');

        $this->assertSame('Running', $owner->sport(1)->name);
        $this->assertSame('Race', $owner->type(3)->abbreviation);
        $this->assertSame('Shoes', $owner->equipment(5)->name);
        $this->assertSame('Morning', $owner->tag(7)->name);
        $this->assertNull($owner->sport(2)->id);
        $this->assertNull($owner->type(4)->id);
        $this->assertNull($owner->equipment(6)->id);
        $this->assertNull($owner->tag(8)->id);
        $this->assertSame('Foreign sport', $viewer->sport(2)->name);
        $this->assertSame('Foreign type', $viewer->type(4)->abbreviation);
        $this->assertSame('Foreign equipment', $viewer->equipment(6)->name);
        $this->assertSame('Foreign tag', $viewer->tag(8)->name);
        $this->assertNull($viewer->sport(1)->id);
    }

    /**
     * @param array<int, int> $expected
     */
    #[DataProvider('heartRateSeries')]
    public function testHeartRateHistogramOfAnActivity(array $expected, ?string $time, ?string $heartRate, int $accountId = 10): void
    {
        $this->connection->executeStatement('CREATE TABLE custom_trackdata (activityid INTEGER, accountid INTEGER, time TEXT, heartrate TEXT)');
        $this->connection->executeStatement('INSERT INTO custom_trackdata VALUES (42, ?, ?, ?)', [$accountId, $time, $heartRate]);

        $this->assertSame($expected, new DbalDatasetMetadata($this->connection, 10, 'custom_')->heartRateHistogram(42));
    }

    /**
     * @return iterable<string, array{0: array<int, int>, 1: string|null, 2: string|null, 3?: int}>
     */
    public static function heartRateSeries(): iterable
    {
        yield 'seconds by ascending heart rate, missing values are ignored' => [[
            120 => 15,
            140 => 5,
        ], '5|10|15|20|30', '120|140||0|120'];
        yield 'no heart rate' => [[], '5|10', null];
        yield 'no time' => [[], null, '120|130'];
        yield 'time is not ascending' => [[], '10|5', '120|130'];
        yield 'more heart rates than points in time' => [[], '5', '120|130'];
        yield 'activity of another account' => [[], '5|10', '120|130', 20];
    }

    /**
     * @param array<int, int> $expected
     */
    #[DataProvider('distanceSeries')]
    public function testPaceHistogramOfAnActivity(array $expected, ?string $time, ?string $distance, int $accountId = 10): void
    {
        $this->connection->executeStatement('CREATE TABLE custom_trackdata (activityid INTEGER, accountid INTEGER, time TEXT, distance TEXT)');
        $this->connection->executeStatement('INSERT INTO custom_trackdata VALUES (42, ?, ?, ?)', [$accountId, $time, $distance]);

        $this->assertEquals($expected, new DbalDatasetMetadata($this->connection, 10, 'custom_')->paceHistogram(42));
    }

    /**
     * @return iterable<string, array{0: array<int, int>, 1: string|null, 2: string|null, 3?: int}>
     */
    public static function distanceSeries(): iterable
    {
        $time = implode('|', range(30, 600, 30));
        $distance = implode('|', [...range(0.1, 1.1, 0.1), ...range(1.15, 1.55, 0.05)]);

        yield 'seconds by average pace of ten points' => [[
            300 => 300,
            600 => 300,
        ], $time, $distance];
        yield 'no distance' => [[], $time, null];
        yield 'no time' => [[], null, $distance];
        yield 'activity of another account' => [[], $time, $distance, 20];
    }

    public function testActivityWithoutTrackDataHasNoHeartRateHistogram(): void
    {
        $this->connection->executeStatement('CREATE TABLE custom_trackdata (activityid INTEGER, accountid INTEGER, time TEXT, heartrate TEXT)');

        $this->assertSame([], new DbalDatasetMetadata($this->connection, 10, 'custom_')->heartRateHistogram(42));
    }

    public function testSportOrderingRemainsExplicitAfterMetadataWasLoaded(): void
    {
        $this->connection->executeStatement("INSERT INTO custom_sport VALUES (9, 10, 'Zulu', 'fa-running', 3), (10, 10, 'Alpha', 'fa-running', 3)");
        $translator = new FakeTranslator();
        $ascending = new RunalyzeConfigurationList($translator, [
            'activity-form.TRAINING_SORT_SPORTS' => DatabaseOrder::ASC,
        ]);
        $descending = new RunalyzeConfigurationList($translator, [
            'activity-form.TRAINING_SORT_SPORTS' => DatabaseOrder::DESC,
        ]);
        $metadata = new DbalDatasetMetadata($this->connection, 10, 'custom_');
        $ids = static fn (array $sports): array => array_map(static fn (SportDetails $sport): ?int => $sport->id, $sports);

        $this->assertSame('Running', $metadata->sport(1)->name);
        $this->assertSame([1, 9, 10], $ids($metadata->allSports($ascending->getActivityForm()->getDatabaseOrderForSport())));
        $this->assertSame([10, 9, 1], $ids($metadata->allSports($descending->getActivityForm()->getDatabaseOrderForSport())));
        $this->assertSame([1, 9, 10], $ids($metadata->allSports($ascending->getActivityForm()->getDatabaseOrderForSport())));

        $descending->set('activity-form.TRAINING_SORT_SPORTS', DatabaseOrder::ALPHA);

        $this->assertSame([10, 1, 9], $ids($metadata->allSports($descending->getActivityForm()->getDatabaseOrderForSport())));
        $this->assertSame([10, 1, 9], $ids(new DbalDatasetMetadata($this->connection, 10, 'custom_')->allSports($descending->getActivityForm()->getDatabaseOrderForSport())));
    }

    public function testMetadataCacheIsLocalToTheProvider(): void
    {
        $metadata = new DbalDatasetMetadata($this->connection, 10, 'custom_');

        $this->assertSame('Morning', $metadata->tag(7)->name);
        $this->connection->executeStatement("UPDATE custom_tag SET tag = 'Evening' WHERE id = 7");

        $this->assertSame('Morning', $metadata->tag(7)->name);
        $this->assertSame('Evening', new DbalDatasetMetadata($this->connection, 10, 'custom_')->tag(7)->name);
    }

    public function testDatasetFormattingUsesTheSelectedAccountConfiguration(): void
    {
        $translator = new FakeTranslator();
        $metadata = new DbalDatasetMetadata($this->connection, 10, 'custom_');
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            'general.HEART_RATE_UNIT' => 'hfmax',
            'general.ENERGY_UNIT' => 'kJ',
            'general.TEMPERATURE_UNIT' => '°F',
            'general.RUNNINGSPORT' => '1',
            'activity-view.TRAINING_DECIMALS' => '2',
            'data.HF_MAX' => '180',
            'data.HF_REST' => '60',
            'data.VO2MAX_FORM' => '60',
            'vo2max.VO2MAX_MANUAL_CORRECTOR' => '1.2',
            'vo2max.VO2MAX_USE_CORRECTION_FOR_ELEVATION' => 'true',
        ]);
        $context = new DatasetContext([
            'id' => 42,
            'sportid' => 1,
            'distance' => 10.0,
            'elevation' => 100,
            'stride_length' => 100,
            'kcal' => 100,
            'temperature' => 20.0,
            'wind_speed' => 16.0,
            'pulse_avg' => 135,
            'pulse_max' => 162,
            'cadence' => 80,
            'vo2max' => 40.0,
            'vo2max_with_elevation' => 50.0,
            'use_vo2max' => 1,
        ], $translator, $metadata, isShared: true, configuration: $configuration);

        $this->assertSame("6.21\u{A0}mi", $context->dataview()->distance());
        $this->assertSame('ft', $context->dataview()->elevation()->unit());
        $this->assertSame("3.3\u{A0}ft", DatasetKey::StrideLength->column($translator)->contentFor($context));
        $this->assertSame("419\u{A0}kJ", DatasetKey::Energy->column($translator)->contentFor($context));
        $this->assertSame("68\u{A0}°F", DatasetKey::Temperature->column($translator)->contentFor($context));
        $this->assertSame("68\u{A0}°F", $context->activity()->weather()->temperature()->string());
        $this->assertSame("10\u{A0}mph", $context->activity()->weather()->windSpeed()->string());
        $this->assertSame("75\u{A0}%", $context->dataview()->hrAvg()->string());
        $this->assertSame("90\u{A0}%", $context->dataview()->hrMax()->string());
        $this->assertSame('spm', $context->dataview()->cadence()->unitAsString());
        $this->assertEqualsWithDelta(50.0, $context->dataview()->usedVO2maxValue(), PHP_FLOAT_EPSILON);
        $this->assertSame('60.00', $context->dataview()->vo2max());
        $this->assertStringContainsString('fa-arrow-right', $context->dataview()->effectiveVO2maxIcon());

        $context->setActivityData([
            'id' => 43,
            'sportid' => 1,
            'distance' => 5.0,
            'pulse_avg' => 90,
            'vo2max' => 45.0,
        ]);

        $this->assertSame("3.11\u{A0}mi", $context->dataview()->distance());
        $this->assertSame("50\u{A0}%", $context->dataview()->hrAvg()->string());
        $this->assertEqualsWithDelta(45.0, $context->dataview()->usedVO2maxValue(), PHP_FLOAT_EPSILON);
        $this->assertSame('', DatasetKey::Temperature->column($translator)->contentFor($context));
        $this->assertTrue($context->activity()->weather()->windSpeed()->isUnknown());
    }

    public function testContextWithoutSportRejectsSportAccess(): void
    {
        $translator = new FakeTranslator();
        $context = new DatasetContext([
            'id' => 42,
        ], $translator, new DbalDatasetMetadata($this->connection, 10, 'custom_'));

        $this->assertFalse($context->hasSport());
        $this->expectException(LogicException::class);
        $context->sport();
    }

    public function testContextWithoutTypeRejectsTypeAccess(): void
    {
        $translator = new FakeTranslator();
        $context = new DatasetContext([
            'id' => 42,
        ], $translator, new DbalDatasetMetadata($this->connection, 10, 'custom_'));

        $this->assertFalse($context->hasType());
        $this->expectException(LogicException::class);
        $context->type();
    }

    public function testSharedDatasetRenderingUsesTheProvidedMetadata(): void
    {
        $translator = new FakeTranslator();
        $metadata = new DbalDatasetMetadata($this->connection, 10, 'custom_');
        $context = new DatasetContext([
            'id' => 42,
            'sportid' => 1,
            'typeid' => 3,
            'concat_equipment' => '5,5',
            'concat_tags' => '7,7',
        ], $translator, $metadata, isShared: true);
        $configuration = DatasetConfiguration::fromRows([
            [
                'keyid' => DatasetKey::Type->value,
                'active' => 1,
                'privacy' => 1,
            ],
            [
                'keyid' => DatasetKey::MainEquipment->value,
                'active' => 1,
                'privacy' => 1,
            ],
            [
                'keyid' => DatasetKey::Tags->value,
                'active' => 1,
                'privacy' => 1,
            ],
        ], $translator);
        $table = new DatasetTable($configuration, $translator);

        $this->assertSame('Running', $context->sport()->name);
        $this->assertSame('<strong>Race</strong>', $this->renderCell(DatasetKey::Type->column($translator)->contentFor($context)));
        $this->assertSame('Shoes', DatasetKey::MainEquipment->column($translator)->contentFor($context));
        $this->assertSame('#Morning ', DatasetKey::Tags->column($translator)->contentFor($context));
        $this->assertStringContainsString('Shoes', $this->renderCell(DatasetKey::CompleteEquipment->column($translator)->contentFor($context)));
        $this->assertSame(['<strong>Race</strong>', 'Shoes', '#Morning'], array_map($this->renderCell(...), $table->cells($context)));

        $context->setActivityData([
            'id' => 43,
            'sportid' => 1,
        ]);

        $this->assertFalse($context->hasType());
        $this->assertSame('', DatasetKey::Tags->column($translator)->contentFor($context));
    }

    public function testDatasetTablesKeepTheirOwnTranslator(): void
    {
        $firstTranslator = $this->createStub(TranslatorInterface::class);
        $firstTranslator->method('trans')->willReturn('First distance');
        $secondTranslator = $this->createStub(TranslatorInterface::class);
        $secondTranslator->method('trans')->willReturn('Second distance');
        $configuration = DatasetConfiguration::fromRows([
            [
                'keyid' => DatasetKey::Distance->value,
                'active' => 1,
                'privacy' => 1,
            ],
        ], $firstTranslator);

        $first = new DatasetTable($configuration, $firstTranslator);
        $second = new DatasetTable($configuration, $secondTranslator);
        foreach ([$first, $second] as $table) {
            $table->cells(new DatasetContext(new ActivityDetails([
                'distance' => 10,
            ], $firstTranslator), $firstTranslator, $this->createStub(DatasetMetadataProvider::class)));
        }

        $this->assertSame(['First distance'], array_column($first->columns(), 'label'));
        $this->assertSame(['Second distance'], array_column($second->columns(), 'label'));
        $this->assertSame('Second distance', DatasetKey::Distance->column($secondTranslator)->label());
        $this->assertSame(['First distance'], array_column($first->columns(), 'label'));
    }
}
