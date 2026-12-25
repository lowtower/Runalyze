<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Weather;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WindDegree;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WindIcon;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WindSpeed;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class WindIconTest extends TestCase
{
    private function codeFor(?int $speed, ?int $degree): string
    {
        $translator = new FakeTranslator();

        return new WindIcon(new WindSpeed($translator, $speed), new WindDegree($translator, $degree), $translator)->code();
    }

    public function testNothingIsShownWithoutWindData(): void
    {
        $this->assertSame('', $this->codeFor(null, null));
    }

    public function testDirectionIsShownAsRotatedArrow(): void
    {
        $code = $this->codeFor(null, 90);

        $this->assertStringContainsString('<span class="windicon-direction" style="transform:rotate(90deg);"></span> ?</span>', $code);
        $this->assertStringStartsWith('<span class="windicon" rel="tooltip" title="Wind: ', $code);
    }

    public function testSpeedIsShownWithoutArrowIfTheDirectionIsUnknown(): void
    {
        $code = $this->codeFor(25, null);

        $this->assertStringNotContainsString('windicon-direction', $code);
        $this->assertStringEndsWith('>4</span>', $code);
    }
}
