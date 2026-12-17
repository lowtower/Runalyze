<?php

declare(strict_types=1);

namespace Runalyze\Parameter\Application;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class ElevationMethodTest extends \PHPUnit\Framework\TestCase
{
    protected ElevationMethod $object;

    protected function setUp(): void
    {
        $this->object = new ElevationMethod(new \Runalyze\Tests\Fake\FakeTranslator());
    }

    public function testDefaultValueIsThreshold(): void
    {
        $this->assertSame(ElevationMethod::THRESHOLD, $this->object->value());
        $this->assertTrue($this->object->usesThreshold());
        $this->assertFalse($this->object->usesNone());
        $this->assertFalse($this->object->usesDouglasPeucker());
        $this->assertFalse($this->object->usesReumannWitkam());
    }

    public function testNoneMethod(): void
    {
        $this->object->set(ElevationMethod::NONE);

        $this->assertSame(ElevationMethod::NONE, $this->object->value());
        $this->assertTrue($this->object->usesNone());
        $this->assertFalse($this->object->usesThreshold());
        $this->assertFalse($this->object->usesDouglasPeucker());
    }

    public function testThresholdMethod(): void
    {
        $this->object->set(ElevationMethod::THRESHOLD);

        $this->assertSame(ElevationMethod::THRESHOLD, $this->object->value());
        $this->assertFalse($this->object->usesNone());
        $this->assertTrue($this->object->usesThreshold());
        $this->assertFalse($this->object->usesDouglasPeucker());
    }

    public function testDouglasPeuckerMethod(): void
    {
        $this->object->set(ElevationMethod::DOUGLAS_PEUCKER);

        $this->assertSame(ElevationMethod::DOUGLAS_PEUCKER, $this->object->value());
        $this->assertFalse($this->object->usesNone());
        $this->assertFalse($this->object->usesThreshold());
        $this->assertTrue($this->object->usesDouglasPeucker());
    }

    public function testReumannWitkamMethod(): void
    {
        $this->object->set(ElevationMethod::REUMANN_WITKAM);

        $this->assertSame(ElevationMethod::REUMANN_WITKAM, $this->object->value());
        $this->assertTrue($this->object->usesReumannWitkam());
        $this->assertFalse($this->object->usesThreshold());
        $this->assertFalse($this->object->usesNone());
        $this->assertFalse($this->object->usesDouglasPeucker());
    }
}
