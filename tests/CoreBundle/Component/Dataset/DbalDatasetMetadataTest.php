<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfiguration;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetTable;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DbalDatasetMetadata;
use Runalyze\Dataset\Context;
use Runalyze\Dataset\Keys;
use Runalyze\Tests\Fake\FakeTranslator;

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

    public function testMetadataCacheIsLocalToTheProvider(): void
    {
        $metadata = new DbalDatasetMetadata($this->connection, 10, 'custom_');

        $this->assertSame('Morning', $metadata->tag(7)->tag());
        $this->connection->executeStatement("UPDATE custom_tag SET tag = 'Evening' WHERE id = 7");

        $this->assertSame('Morning', $metadata->tag(7)->tag());
        $this->assertSame('Evening', new DbalDatasetMetadata($this->connection, 10, 'custom_')->tag(7)->tag());
    }

    public function testSharedDatasetRenderingUsesTheProvidedMetadata(): void
    {
        $translator = new FakeTranslator();
        $metadata = new DbalDatasetMetadata($this->connection, 10, 'custom_');
        $context = new Context([
            'id' => 42,
            'sportid' => 1,
            'typeid' => 3,
            'concat_equipment' => '5,5',
            'concat_tags' => '7,7',
        ], 10, isShared: true, translator: $translator, metadata: $metadata);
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
}
