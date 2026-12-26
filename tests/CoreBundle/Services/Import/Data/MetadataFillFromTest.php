<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import\Data;

use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Services\Import\Data\Metadata;

final class MetadataFillFromTest extends \PHPUnit\Framework\TestCase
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

        $this->FirstMetadata->fillFrom($this->SecondMetadata);

        $this->assertEquals(123456789, $this->FirstMetadata->getTimestamp());
    }

    public function testMergingCreatorDetails(): void
    {
        $this->FirstMetadata->setCreator('foo');
        $this->SecondMetadata->setCreator('', 'bar');

        $this->FirstMetadata->fillFrom($this->SecondMetadata);

        $this->assertEquals('foo', $this->FirstMetadata->getCreator());
        $this->assertEquals('bar', $this->FirstMetadata->getCreatorDetails());
    }

    public function testMissingSportIsTakenFromSecondFile(): void
    {
        $this->SecondMetadata->setInternalSport(InternalSport::Rowing);

        $this->FirstMetadata->fillFrom($this->SecondMetadata);

        $this->assertSame(InternalSport::Rowing, $this->FirstMetadata->getInternalSport());
    }

    public function testKnownSportIsNotOverridden(): void
    {
        $this->FirstMetadata->setInternalSport(InternalSport::Running);
        $this->SecondMetadata->setInternalSport(InternalSport::Rowing);

        $this->FirstMetadata->fillFrom($this->SecondMetadata);

        $this->assertSame(InternalSport::Running, $this->FirstMetadata->getInternalSport());
    }

    public function testMergingEquipment(): void
    {
        $this->FirstMetadata->addEquipment('Foo');
        $this->SecondMetadata->addEquipment('Bar');

        $this->FirstMetadata->fillFrom($this->SecondMetadata);

        $this->assertEquals(['Foo', 'Bar'], $this->FirstMetadata->getEquipmentNames());
    }
}
