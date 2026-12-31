<?php

declare(strict_types=1);

namespace App\Tests\Component\Chart;

use App\Component\Chart\ChartColor;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class ChartColorTest extends TestCase
{
    public function testLightAndDarkThemeDefineEveryColor(): void
    {
        $stylesheet = (string) file_get_contents(__DIR__ . '/../../../assets/styles/app.css');

        foreach (ChartColor::cases() as $color) {
            $this->assertSame(2, preg_match_all('/^ +--color-' . $color->value . ': #[0-9a-f]{6};$/m', $stylesheet), $color->name);
        }
    }
}
