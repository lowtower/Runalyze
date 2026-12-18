<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Cadence;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Cadence\Running;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class RunningTest extends TestCase
{
    public function testValue(): void
    {
        $Cadence = new Running(new FakeTranslator(), 90);

        $this->assertSame(180, $Cadence->value());
    }

    public function testFactor(): void
    {
        $Cadence = new Running(new FakeTranslator());

        $this->assertEquals(160, $Cadence->useFactor(80));
    }

    public function testManipulatingArray(): void
    {
        $array = [70, 80, 90, 100, 105];
        $Cadence = new Running(new FakeTranslator());
        $Cadence->manipulateArray($array);

        $this->assertEquals([140, 160, 180, 200, 210], $array);
    }
}
