<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Weather;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\HeatIndexEffect;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class HeatIndexEffectTest extends TestCase
{
    public function testThatDescriptionCanBeCalledForAllLevels(): void
    {
        foreach (HeatIndexEffect::getEnum() as $level) {
            $description = HeatIndexEffect::description($level, new FakeTranslator());
            $this->assertIsString($description, "Description for level {$level} should be a string.");
            $this->assertNotEmpty($description, "Description for level {$level} should not be empty.");
        }
    }

    public function testThatLabelCanBeCalledForAllLevels(): void
    {
        foreach (HeatIndexEffect::getEnum() as $level) {
            $label = HeatIndexEffect::label($level, new FakeTranslator());
            $this->assertIsString($label, "Label for level {$level} should be a string.");
            $this->assertNotEmpty($label, "Label for level {$level} should not be empty.");
        }
    }

    public function testThatIconCanBeCalledForAllLevels(): void
    {
        foreach (HeatIndexEffect::getEnum() as $level) {
            $icon = HeatIndexEffect::icon($level, new FakeTranslator());
            $this->assertIsString($icon, "Icon for level {$level} should be a string.");
            $this->assertStringContainsString('<i', $icon, "Icon for level {$level} should contain an <i> tag.");
            $this->assertStringContainsString('fa', $icon, "Icon for level {$level} should contain a FontAwesome class.");
        }
    }

    public function testSomeLevels(): void
    {
        $this->assertSame(HeatIndexEffect::NO_EFFECT, HeatIndexEffect::levelFor(79));
        $this->assertSame(HeatIndexEffect::CAUTION, HeatIndexEffect::levelFor(90));
        $this->assertSame(HeatIndexEffect::EXTREME_CAUTION, HeatIndexEffect::levelFor(91));
        $this->assertSame(HeatIndexEffect::DANGER, HeatIndexEffect::levelFor(105));
        $this->assertSame(HeatIndexEffect::EXTREME_DANGER, HeatIndexEffect::levelFor(140));
    }

    public function testUnknownEffectHasNoLabel(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Provided level -1 is invalid.');

        HeatIndexEffect::label(-1, new FakeTranslator());
    }

    public function testUnknownEffectHasNoDescription(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Provided level -1 is invalid.');

        HeatIndexEffect::description(-1, new FakeTranslator());
    }
}
