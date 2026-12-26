<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\Boolean;

#[Group('default')]
final class BooleanTest extends TestCase
{
    private Boolean $object;

    protected function setUp(): void
    {
        $this->object = new Boolean(true);
    }

    public function testConstructorStoresRawBooleanValue(): void
    {
        $this->assertTrue($this->object->value());
        $this->assertIsBool($this->object->value());
    }

    public function testValueAsStringReturnsTrueForTruthyValue(): void
    {
        $this->assertSame('true', $this->object->valueAsString());
    }

    public function testSetChangesValueAndItsStringRepresentation(): void
    {
        $this->object->set(false);

        $this->assertFalse($this->object->value());
        $this->assertSame('false', $this->object->valueAsString());
    }
}
