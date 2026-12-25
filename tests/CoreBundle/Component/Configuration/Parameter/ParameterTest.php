<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\Parameter;

#[Group('default')]
final class ParameterTest extends TestCase
{
    public function testConstructorStoresInitialValue(): void
    {
        $parameter = new Parameter('OpenStreetMap');

        $this->assertSame('OpenStreetMap', $parameter->value());
    }

    public function testSetOverwritesValue(): void
    {
        $parameter = new Parameter('initial');
        $parameter->set('updated');

        $this->assertSame('updated', $parameter->value());
    }

    public function testValueAsStringReturnsStringValueUnchanged(): void
    {
        $parameter = new Parameter('OpenStreetMap');

        $this->assertSame('OpenStreetMap', $parameter->valueAsString());
    }

    public function testValueAsStringCastsNonStringValueToString(): void
    {
        $parameter = new Parameter(42);

        $this->assertSame('42', $parameter->valueAsString());
    }
}
