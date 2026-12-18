<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use LogicException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DatabaseOrder;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfiguration;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetTable;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DbalDatasetMetadata;
use Runalyze\Dataset\Keys;
use Runalyze\Model\Sport\Entity as SportEntity;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('requiresSqlite')]
final class DbalDatasetMetadataTest extends TestCase
{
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

        $this->assertSame('Running', $owner->sport(1)->name());
        $this->assertSame('Race', $owner->type(3)->abbreviation());
        $this->assertSame('Shoes', $owner->equipment(5)->name());
        $this->assertSame('Morning', $owner->tag(7)->tag());
        $this->assertNull($owner->sport(2)->id());
        $this->assertNull($owner->type(4)->id());
        $this->assertNull($owner->equipment(6)->id());
        $this->assertNull($owner->tag(8)->id());
        $this->assertSame('Foreign sport', $viewer->sport(2)->name());
        $this->assertSame('Foreign type', $viewer->type(4)->abbreviation());
        $this->assertSame('Foreign equipment', $viewer->equipment(6)->name());
        $this->assertSame('Foreign tag', $viewer->tag(8)->tag());
        $this->assertNull($viewer->sport(1)->id());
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
        $ids = static fn (array $sports): array => array_map(static fn (SportEntity $sport): ?int => $sport->id(), $sports);

        $this->assertSame('Running', $metadata->sport(1)->name());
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

        $this->assertSame('Morning', $metadata->tag(7)->tag());
        $this->connection->executeStatement("UPDATE custom_tag SET tag = 'Evening' WHERE id = 7");

        $this->assertSame('Morning', $metadata->tag(7)->tag());
        $this->assertSame('Evening', new DbalDatasetMetadata($this->connection, 10, 'custom_')->tag(7)->tag());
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

        $this->assertSame('6.21&nbsp;mi', $context->dataview()->distance());
        $this->assertSame('ft', $context->dataview()->elevation()->unit());
        $this->assertSame('3.3&nbsp;ft', Keys::get(Keys::STRIDE_LENGTH, $translator)->stringFor($context));
        $this->assertSame('419&nbsp;kJ', Keys::get(Keys::ENERGY, $translator)->stringFor($context));
        $this->assertSame('68&nbsp;°F', Keys::get(Keys::TEMPERATURE, $translator)->stringFor($context));
        $this->assertSame('68&nbsp;°F', $context->activity()->weather()->temperature()->string());
        $this->assertSame('10&nbsp;mph', $context->activity()->weather()->windSpeed()->string());
        $this->assertSame('75&nbsp;%', $context->dataview()->hrAvg()->string());
        $this->assertSame('90&nbsp;%', $context->dataview()->hrMax()->string());
        $this->assertSame('spm', $context->dataview()->cadence()->unitAsString());
        $this->assertEqualsWithDelta(50.0, $context->dataview()->usedVO2maxValue(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(60.0, $context->dataview()->vo2max()->exactValue(), PHP_FLOAT_EPSILON);
        $this->assertStringContainsString('fa-arrow-right', $context->dataview()->effectiveVO2maxIcon());

        $context->setActivityData([
            'id' => 43,
            'sportid' => 1,
            'distance' => 5.0,
            'pulse_avg' => 90,
            'vo2max' => 45.0,
        ]);

        $this->assertSame('3.11&nbsp;mi', $context->dataview()->distance());
        $this->assertSame('50&nbsp;%', $context->dataview()->hrAvg()->string());
        $this->assertEqualsWithDelta(45.0, $context->dataview()->usedVO2maxValue(), PHP_FLOAT_EPSILON);
        $this->assertSame('', Keys::get(Keys::TEMPERATURE, $translator)->stringFor($context));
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
                'keyid' => Keys::TYPE,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
            [
                'keyid' => Keys::MAIN_EQUIPMENT,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
            [
                'keyid' => Keys::TAGS,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
        ], $translator);
        $table = new DatasetTable($configuration, $translator);

        $this->assertSame('Running', $context->sport()->name());
        $this->assertSame('<strong>Race</strong>', Keys::get(Keys::TYPE, $translator)->stringFor($context));
        $this->assertSame('Shoes', Keys::get(Keys::MAIN_EQUIPMENT, $translator)->stringFor($context));
        $this->assertSame('#Morning ', Keys::get(Keys::TAGS, $translator)->stringFor($context));
        $this->assertStringContainsString('Shoes', Keys::get(Keys::COMPLETE_EQUIPMENT, $translator)->stringFor($context));
        $this->assertStringContainsString('Shoes', $table->codeForColumns($context));
        $this->assertStringContainsString('#Morning ', $table->codeForColumns($context));
        $this->assertStringNotContainsString('Foreign', $table->codeForColumns($context));

        $context->setActivityData([
            'id' => 43,
            'sportid' => 1,
        ]);

        $this->assertFalse($context->hasType());
        $this->assertSame('', Keys::get(Keys::TAGS, $translator)->stringFor($context));
    }

    public function testDatasetTablesKeepTheirOwnTranslator(): void
    {
        $firstTranslator = $this->createStub(TranslatorInterface::class);
        $firstTranslator->method('trans')->willReturn('First distance');
        $secondTranslator = $this->createStub(TranslatorInterface::class);
        $secondTranslator->method('trans')->willReturn('Second distance');
        $configuration = DatasetConfiguration::fromRows([
            [
                'keyid' => Keys::DISTANCE,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
        ], $firstTranslator);

        Keys::keepInstances();

        try {
            $first = new DatasetTable($configuration, $firstTranslator);
            $second = new DatasetTable($configuration, $secondTranslator);

            $this->assertSame('<td><span rel="tooltip" title="First distance">First distance</span></td>', $first->codeForColumnLabels());
            $this->assertSame('<td><span rel="tooltip" title="Second distance">Second distance</span></td>', $second->codeForColumnLabels());
            $this->assertSame('Second distance', Keys::get(Keys::DISTANCE, $secondTranslator)->label());
            $this->assertSame('<td><span rel="tooltip" title="First distance">First distance</span></td>', $first->codeForColumnLabels());
        } finally {
            Keys::keepInstances(false);
        }
    }
}
