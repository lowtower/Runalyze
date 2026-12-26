<?php

declare(strict_types=1);

namespace App\Tests\Component\Tool\Anova\QueryValue;

use App\Component\Configuration\UnitSystem;
use App\Component\Tool\Anova\QueryValue\Cadence;
use App\Component\Unit\LinearUnit;
use PHPUnit\Framework\TestCase;

final class CadenceTest extends TestCase
{
    public function testGetColumnReturnsCadence(): void
    {
        $cadence = new Cadence();

        $reflection = new \ReflectionObject($cadence);
        $method = $reflection->getMethod('getColumn');

        $this->assertSame('cadence', $method->invoke($cadence));
    }

    public function testGetValueUnitDelegatesToUnitSystemsCadenceUnit(): void
    {
        $expectedUnit = new LinearUnit('rpm');

        $unitSystem = $this->createMock(UnitSystem::class);
        $unitSystem->expects($this->once())
            ->method('getCadenceUnit')
            ->willReturn($expectedUnit);

        $cadence = new Cadence();
        $result = $cadence->getValueUnit($unitSystem);

        $this->assertSame($expectedUnit, $result);
    }
}
