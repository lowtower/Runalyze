<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityRouteBreak;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class ActivityRouteBreakTest extends TestCase
{
    protected ActivityRouteBreak $object;

    protected function setUp(): void
    {
        $this->object = new ActivityRouteBreak(new FakeTranslator());
    }

    public function testDefaultValueIsFifteenSecondsAndNeverIsFalse(): void
    {
        $this->assertSame('15', $this->object->value());
        $this->assertFalse($this->object->never());
    }

    public function testNeverReturnsTrueForNoBreakOption(): void
    {
        $this->object->set(ActivityRouteBreak::NO_BREAK);

        $this->assertSame(ActivityRouteBreak::NO_BREAK, $this->object->value());
        $this->assertTrue($this->object->never());
    }

    public function testNeverReturnsFalseForAnyTimedOption(): void
    {
        foreach (['15', '30', '60', '120', '240', '300', '600'] as $option) {
            $this->object->set($option);

            $this->assertFalse($this->object->never());
            $this->assertSame($option, $this->object->value());
        }
    }

    public function testUnknownValueFallsBackToDefault(): void
    {
        $this->object->set(ActivityRouteBreak::NO_BREAK);
        $this->object->set('unknown');

        $this->assertSame('15', $this->object->value());
        $this->assertFalse($this->object->never());
    }

    public function testOptionsUseInjectedTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $parameter = new ActivityRouteBreak($translator);

        $this->assertSame([
            ActivityRouteBreak::NO_BREAK => 'translated: never',
            '15' => 'translated: at too big distance (15s)',
            '30' => 'translated: at too big distance (30s)',
            '60' => 'translated: at too big distance (60s)',
            '120' => 'translated: at too big distance (120s)',
            '240' => 'translated: at too big distance (240s)',
            '300' => 'translated: at too big distance (300s)',
            '600' => 'translated: at too big distance (600s)',
        ], $parameter->options());
    }
}
