<?php

declare(strict_types=1);

namespace App\Tests\Component\Configuration\Parameter;

use App\Component\Configuration\Parameter\ColorTheme;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class ColorThemeTest extends TestCase
{
    #[TestWith(['light', 'runalyze'])]
    #[TestWith(['dark', 'runalyze-dark'])]
    #[TestWith(['system', null])]
    #[TestWith(['unknown', null])]
    public function testNameOfTheTheme(string $value, ?string $expected): void
    {
        $theme = new ColorTheme(new FakeTranslator());
        $theme->set($value);

        $this->assertSame($expected, $theme->themeName());
    }
}
