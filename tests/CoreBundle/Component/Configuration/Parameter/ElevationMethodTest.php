<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ElevationMethod;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class ElevationMethodTest extends TestCase
{
    protected ElevationMethod $object;

    protected function setUp(): void
    {
        $this->object = new ElevationMethod(new FakeTranslator());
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

    public function testOptionsUseInjectedTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $parameter = new ElevationMethod($translator);

        $this->assertSame([
            ElevationMethod::NONE => 'translated: no smoothing',
            ElevationMethod::THRESHOLD => 'translated: Threshold method',
            ElevationMethod::DOUGLAS_PEUCKER => 'translated: Douglas-Peucker-Algorithm',
            ElevationMethod::REUMANN_WITKAM => 'translated: Reumann-Witkam',
        ], $parameter->options());
    }
}
