<?php

declare(strict_types=1);

namespace App\Tests\Console;

use App\Console\AnsiToHtmlConverter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class AnsiToHtmlConverterTest extends TestCase
{
    #[DataProvider('codes')]
    public function testCodeIsConvertedToAStyle(string $code, string $style): void
    {
        $this->assertSame(
            '<span style="' . $style . '">Text</span>',
            (string) AnsiToHtmlConverter::convert("\033[" . $code . "mText\033[0m")
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function codes(): iterable
    {
        yield 'black foreground (30)' => ['30', 'color:var(--color-console-black)'];
        yield 'red foreground (31)' => ['31', 'color:var(--color-console-red)'];
        yield 'green foreground (32)' => ['32', 'color:var(--color-console-green)'];
        yield 'yellow foreground (33)' => ['33', 'color:var(--color-console-yellow)'];
        yield 'blue foreground (34)' => ['34', 'color:var(--color-console-blue)'];
        yield 'magenta foreground (35)' => ['35', 'color:var(--color-console-magenta)'];
        yield 'cyan foreground (36)' => ['36', 'color:var(--color-console-cyan)'];
        yield 'white foreground (37)' => ['37', 'color:var(--color-console-white)'];
        yield 'black background (40)' => ['40', 'background-color:var(--color-neutral)'];
        yield 'red background (41)' => ['41', 'background-color:var(--color-error);color:var(--color-error-content)'];
        yield 'green background (42)' => ['42', 'background-color:var(--color-success);color:var(--color-success-content)'];
        yield 'yellow background (43)' => ['43', 'background-color:var(--color-warning);color:var(--color-warning-content)'];
        yield 'blue background (44)' => ['44', 'background-color:var(--color-info);color:var(--color-info-content)'];
        yield 'magenta background (45)' => ['45', 'background-color:var(--color-secondary);color:var(--color-secondary-content)'];
        yield 'cyan background (46)' => ['46', 'background-color:var(--color-accent);color:var(--color-accent-content)'];
        yield 'white background (47)' => ['47', 'background-color:var(--color-neutral-content);color:var(--color-neutral)'];
        yield 'bold (1)' => ['1', 'font-weight:bold'];
        yield 'underline (4)' => ['4', 'text-decoration:underline'];
        yield 'conceal (8)' => ['8', 'visibility:hidden'];
        yield 'unknown code' => ['99', ''];
        yield 'foreground and bold' => ['1;31', 'color:var(--color-console-red);font-weight:bold'];
        yield 'foreground, background and bold' => ['41;31;1', 'color:var(--color-console-red);background-color:var(--color-error);color:var(--color-error-content);font-weight:bold'];
    }

    public function testSeveralColoredTextsAreConverted(): void
    {
        $this->assertSame(
            '<span style="color:var(--color-console-red)">Red</span> and <span style="color:var(--color-console-green)">Green</span>',
            (string) AnsiToHtmlConverter::convert("\033[31mRed\033[39m and \033[32mGreen\033[39m")
        );
    }

    public function testHtmlInTheOutputIsEscaped(): void
    {
        $this->assertSame(
            'Tom &amp; <span style="color:var(--color-console-red)">&lt;b&gt;&quot;Jerry&quot;&lt;/b&gt;</span>',
            (string) AnsiToHtmlConverter::convert("Tom & \033[31m<b>\"Jerry\"</b>\033[39m")
        );
    }

    public function testEmptyOutputStaysEmpty(): void
    {
        $this->assertCount(0, AnsiToHtmlConverter::convert(''));
    }
}
