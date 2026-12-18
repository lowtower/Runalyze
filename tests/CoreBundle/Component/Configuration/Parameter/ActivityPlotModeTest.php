<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityPlotMode;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class ActivityPlotModeTest extends TestCase
{
    private ActivityPlotMode $mode;

    protected function setUp(): void
    {
        $this->mode = new ActivityPlotMode(new FakeTranslator());
    }

    public function testDefaultModeIsSeperated(): void
    {
        $this->assertSame(ActivityPlotMode::SEPERATED, $this->mode->value());
        $this->assertTrue($this->mode->showSeperated());
        $this->assertFalse($this->mode->showPaceAndHR());
        $this->assertFalse($this->mode->showCollection());
    }

    public function testPaceAndHeartRateMode(): void
    {
        $this->mode->set(ActivityPlotMode::PACE_HR);

        $this->assertSame(ActivityPlotMode::PACE_HR, $this->mode->value());
        $this->assertFalse($this->mode->showSeperated());
        $this->assertTrue($this->mode->showPaceAndHR());
        $this->assertFalse($this->mode->showCollection());
    }

    public function testPaceHeartRateAndElevationMode(): void
    {
        $this->mode->set(ActivityPlotMode::PACE_HR_ELEVATION);

        $this->assertSame(ActivityPlotMode::PACE_HR_ELEVATION, $this->mode->value());
        $this->assertFalse($this->mode->showSeperated());
        $this->assertFalse($this->mode->showPaceAndHR());
        $this->assertTrue($this->mode->showCollection());
    }

    public function testUnknownModeFallsBackToDefault(): void
    {
        $this->mode->set(ActivityPlotMode::PACE_HR);
        $this->mode->set('not-a-real-mode');

        $this->assertSame(ActivityPlotMode::SEPERATED, $this->mode->value());
    }

    public function testOptionsUseInjectedTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $parameter = new ActivityPlotMode($translator);

        $this->assertSame([
            ActivityPlotMode::SEPERATED => 'translated: all separated',
            ActivityPlotMode::PACE_HR => 'translated: Pace / Heart rate',
            ActivityPlotMode::PACE_HR_ELEVATION => 'translated: Pace / Heart rate / Elevation',
        ], $parameter->options());
    }
}
