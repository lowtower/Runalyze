<?php

declare(strict_types=1);

namespace App\Tests\Component\Design;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class ColorPaletteTest extends TestCase
{
    private const string PROJECT_DIR = __DIR__ . '/../../..';

    private const float MINIMUM_TEXT_CONTRAST = 4.5;

    private const float MINIMUM_GRAPHIC_CONTRAST = 3.0;

    #[TestWith(['runalyze', 0])]
    #[TestWith(['runalyze-dark', 1])]
    public function testDocumentationListsEveryColorOfTheTheme(string $theme, int $position): void
    {
        $documented = array_map(static fn (array $row): string => $row[$position]['color'], $this->documentedColors());

        $this->assertSame($this->sorted($this->themeColors($theme)), $this->sorted($documented));
    }

    #[TestWith(['runalyze', 0])]
    #[TestWith(['runalyze-dark', 1])]
    public function testDocumentedContrastIsCorrectAndSufficient(string $theme, int $position): void
    {
        $colors = $this->themeColors($theme);

        foreach ($this->documentedColors() as $name => $row) {
            $counterpart = $this->counterpart($name, $colors);

            if ($counterpart === null) {
                $this->assertSame('', $row[$position]['contrast'], $name);

                continue;
            }

            $contrast = $this->contrast($colors[$name], $colors[$counterpart]);
            $isGraphic = $name === 'outline' || str_starts_with($name, 'chart-');

            $this->assertSame(sprintf('%.1f : 1', $contrast), $row[$position]['contrast'], $name);
            $this->assertGreaterThanOrEqual($isGraphic ? self::MINIMUM_GRAPHIC_CONTRAST : self::MINIMUM_TEXT_CONTRAST, $contrast, $name);
        }
    }

    #[TestWith(['runalyze', 0])]
    #[TestWith(['runalyze-dark', 1])]
    public function testImageShowsTheColorsOfTheTheme(string $theme, int $position): void
    {
        $image = $this->read('docs/images/color-palette.svg');
        $half = explode('<g transform=', $image)[$position + 1];
        preg_match_all('/<rect [^>]*fill="(#[0-9a-f]{6})"[^>]*>\n(?:<text [^>]*>Text<\/text>\n)?<text [^>]*>([a-z]+[a-z0-9-]*)[^<]*<\/text>\n<text [^>]*>(#[0-9A-F]{6})<\/text>/', $half, $swatches, PREG_SET_ORDER);
        $colors = $this->themeColors($theme);

        $this->assertCount(substr_count($half, '>#'), $swatches);
        $this->assertNotEmpty($swatches);

        foreach ($swatches as [, $fill, $name, $label]) {
            $this->assertSame($colors[$name], $fill, $name);
            $this->assertSame($colors[$name], strtolower($label), $name);
        }
    }

    public function testShadesOfBlueListTheColorsThatUseThem(): void
    {
        preg_match_all('/^\| \d+ \| `(#[0-9A-F]{6})` \|([^|]*)\|([^|]*)\|$/m', $this->read('docs/color-palette.md'), $shades, PREG_SET_ORDER);

        $this->assertNotEmpty($shades);

        foreach ($shades as [, $value, $light, $dark]) {
            foreach ([
                'runalyze' => $light,
                'runalyze-dark' => $dark,
            ] as $theme => $documented) {
                preg_match_all('/`([a-z0-9-]+)`/', $documented, $names);

                $this->assertSame(array_keys($this->themeColors($theme), strtolower($value), true), $names[1], $value . ' in ' . $theme);
            }
        }
    }

    public function testImageShowsTheDocumentedShadesOfBlue(): void
    {
        preg_match_all('/^\| (\d+) \| `(#[0-9A-F]{6})` \|/m', $this->read('docs/color-palette.md'), $documented);
        preg_match_all('/fill="(#[0-9a-f]{6})"[^>]*>\n<text [^>]*>(\d+)<\/text>\n<text [^>]*>(#[0-9A-F]{6})<\/text>/', $this->read('docs/images/color-palette.svg'), $shown);

        $this->assertNotEmpty($documented[1]);
        $this->assertSame($documented[1], $shown[2]);
        $this->assertSame($documented[2], $shown[3]);
        $this->assertSame($documented[2], array_map(strtoupper(...), $shown[1]));
    }

    /**
     * @return array<string, string>
     */
    private function themeColors(string $theme): array
    {
        $this->assertSame(1, preg_match('/@plugin "daisyui\/theme" \{\s+name: "' . $theme . '";(.*?)\n\}/s', $this->read('assets/styles/app.css'), $block));
        preg_match_all('/--color-([a-z0-9-]+): (#[0-9a-f]{6}|var\(--color-[a-z0-9-]+\));/', $block[1], $matches, PREG_SET_ORDER);
        $colors = [];

        foreach ($matches as [, $name, $value]) {
            $colors[$name] = $colors[substr($value, strlen('var(--color-'), -1)] ?? $value;
        }

        return $colors;
    }

    /**
     * @return array<string, list<array{color: string, contrast: string}>>
     */
    private function documentedColors(): array
    {
        preg_match_all('/^\| [^|]+ \| `([a-z0-9-]+)` \| `(#[0-9A-F]{6})` \|([^|]*)\| `(#[0-9A-F]{6})` \|([^|]*)\|$/m', $this->read('docs/color-palette.md'), $rows, PREG_SET_ORDER);
        $colors = [];

        foreach ($rows as [, $name, $light, $lightContrast, $dark, $darkContrast]) {
            $colors[$name] = [
                [
                    'color' => strtolower($light),
                    'contrast' => trim($lightContrast),
                ],
                [
                    'color' => strtolower($dark),
                    'contrast' => trim($darkContrast),
                ],
            ];
        }

        return $colors;
    }

    /**
     * @param array<string, string> $colors
     */
    private function counterpart(string $name, array $colors): ?string
    {
        return match (true) {
            isset($colors[$name . '-content']) => $name . '-content',
            in_array($name, ['base-100', 'base-200', 'zebra'], true) => 'base-content',
            in_array($name, ['base-content', 'muted', 'outline'], true), str_starts_with($name, 'chart-') => 'base-100',
            $name === 'neutral-emphasis' => 'neutral',
            default => null,
        };
    }

    private function contrast(string $first, string $second): float
    {
        $luminances = [$this->luminance($first), $this->luminance($second)];

        return (max($luminances) + 0.05) / (min($luminances) + 0.05);
    }

    private function luminance(string $color): float
    {
        [$red, $green, $blue] = array_map(
            static function (string $channel): float {
                $value = hexdec($channel) / 255;

                return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            },
            str_split(substr($color, 1), 2)
        );

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }

    /**
     * @param array<string, string> $colors
     *
     * @return array<string, string>
     */
    private function sorted(array $colors): array
    {
        ksort($colors);

        return $colors;
    }

    private function read(string $file): string
    {
        return (string) file_get_contents(self::PROJECT_DIR . '/' . $file);
    }
}
