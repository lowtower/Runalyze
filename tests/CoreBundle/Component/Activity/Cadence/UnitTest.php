<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Cadence;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Cadence\General;
use Runalyze\Bundle\CoreBundle\Component\Activity\Cadence\Running;
use Runalyze\Bundle\CoreBundle\Component\Activity\Cadence\Unit;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class UnitTest extends TestCase
{
    public function testCompleteList(): void
    {
        $this->assertSame([Unit::GENERAL, Unit::RUNNING], Unit::completeList());
    }

    public function testGeneralCadence(): void
    {
        $cadence = new Unit(new FakeTranslator())->get(Unit::GENERAL, 90);

        $this->assertInstanceOf(General::class, $cadence);
        $this->assertSame(90, $cadence->value());
    }

    public function testUnknownIdentifierFallsBackToGeneralCadence(): void
    {
        $cadence = new Unit(new FakeTranslator())->get(99, 60);

        $this->assertInstanceOf(General::class, $cadence);
        $this->assertSame(60, $cadence->value());
    }

    public function testRunningCadence(): void
    {
        $cadence = new Unit(new FakeTranslator())->get(Unit::RUNNING, 170);

        $this->assertInstanceOf(Running::class, $cadence);
        $this->assertSame(340, $cadence->value());
    }

    public function testDefaultValueIsZero(): void
    {
        $cadence = new Unit(new FakeTranslator())->get(Unit::GENERAL);

        $this->assertSame(0, $cadence->value());
    }
}
