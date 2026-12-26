<?php

declare(strict_types=1);

namespace Runalyze\Tests\Parser\Activity\Data\Merge;

use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Parser\Activity\Common\Data\Merge\MetadataMerger;
use Runalyze\Parser\Activity\Common\Data\Metadata;

final class MetadataMergerTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var Metadata
     */
    protected $FirstMetadata;

    /**
     * @var Metadata
     */
    protected $SecondMetadata;

    protected function setUp(): void
    {
        $this->FirstMetadata = new Metadata();
        $this->SecondMetadata = new Metadata();
    }

    public function testThatTimestampIsNotOverridden(): void
    {
        $this->FirstMetadata->setTimestamp(123456789);
        $this->SecondMetadata->setTimestamp(987654321, 120);

        new MetadataMerger($this->FirstMetadata, $this->SecondMetadata)->merge();

        $this->assertEquals(123456789, $this->FirstMetadata->getTimestamp());
    }

    public function testMergingCreatorDetails(): void
    {
        $this->FirstMetadata->setCreator('foo');
        $this->SecondMetadata->setCreator('', 'bar');

        new MetadataMerger($this->FirstMetadata, $this->SecondMetadata)->merge();

        $this->assertEquals('foo', $this->FirstMetadata->getCreator());
        $this->assertEquals('bar', $this->FirstMetadata->getCreatorDetails());
    }

    public function testMissingSportIsTakenFromSecondFile(): void
    {
        $this->SecondMetadata->setInternalSport(InternalSport::Rowing);

        new MetadataMerger($this->FirstMetadata, $this->SecondMetadata)->merge();

        $this->assertSame(InternalSport::Rowing, $this->FirstMetadata->getInternalSport());
    }

    public function testKnownSportIsNotOverridden(): void
    {
        $this->FirstMetadata->setInternalSport(InternalSport::Running);
        $this->SecondMetadata->setInternalSport(InternalSport::Rowing);

        new MetadataMerger($this->FirstMetadata, $this->SecondMetadata)->merge();

        $this->assertSame(InternalSport::Running, $this->FirstMetadata->getInternalSport());
    }

    public function testMergingEquipment(): void
    {
        $this->FirstMetadata->addEquipment('Foo');
        $this->SecondMetadata->addEquipment('Bar');

        new MetadataMerger($this->FirstMetadata, $this->SecondMetadata)->merge();

        $this->assertEquals(['Foo', 'Bar'], $this->FirstMetadata->getEquipmentNames());
    }
}
