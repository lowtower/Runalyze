<?php

declare(strict_types=1);

namespace Runalyze\Tests\View;

use Runalyze\View\RpeColor;

final class RpeColorTest extends \PHPUnit\Framework\TestCase
{
    public function testEmptyObject(): void
    {
        $object = new RpeColor();

        $this->assertSame('transparent', $object->borderColor());
    }

    public function testBackgroundColor(): void
    {
        $rpe = new RpeColor();

        $this->assertSame('transparent', $rpe->setValue(0)->borderColor());

        $this->assertSame('#225ea8', $rpe->setValue(1)->borderColor());
        $this->assertSame('#41b6c4', $rpe->setValue(2)->borderColor());
        $this->assertSame('#41b6c4', $rpe->setValue(3)->borderColor());
        $this->assertSame('#a1dab4', $rpe->setValue(4)->borderColor());
        $this->assertSame('#a1dab4', $rpe->setValue(5)->borderColor());
        $this->assertSame('#fecc5c', $rpe->setValue(6)->borderColor());
        $this->assertSame('#fecc5c', $rpe->setValue(7)->borderColor());
        $this->assertSame('#fd8d3c', $rpe->setValue(8)->borderColor());
        $this->assertSame('#fd8d3c', $rpe->setValue(9)->borderColor());
        $this->assertSame('#e31a1c', $rpe->setValue(10)->borderColor());

        $this->assertSame('transparent', $rpe->setValue(11)->borderColor());
    }
}
