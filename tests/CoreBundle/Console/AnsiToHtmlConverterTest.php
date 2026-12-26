<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Console;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Console\AnsiToHtmlConverter;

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
        yield 'black foreground (30)' => ['30', 'color:rgba(0,0,0,1)'];
        yield 'red foreground (31)' => ['31', 'color:rgba(230,50,50,1)'];
        yield 'green foreground (32)' => ['32', 'color:rgba(50,230,50,1)'];
        yield 'yellow foreground (33)' => ['33', 'color:rgba(230,230,50,1)'];
        yield 'blue foreground (34)' => ['34', 'color:rgba(50,50,230,1)'];
        yield 'magenta foreground (35)' => ['35', 'color:rgba(230,50,150,1)'];
        yield 'cyan foreground (36)' => ['36', 'color:rgba(50,230,230,1)'];
        yield 'white foreground (37)' => ['37', 'color:rgba(250,250,250,1)'];
        yield 'black background (40)' => ['40', 'color:rgba(0,0,0,1)'];
        yield 'red background (41)' => ['41', 'background-color:rgba(230,50,50,1)'];
        yield 'bold (1)' => ['1', 'font-weight:bold'];
        yield 'underline (4)' => ['4', 'text-decoration:underline'];
        yield 'conceal (8)' => ['8', 'visibility:hidden'];
        yield 'unknown code' => ['99', ''];
        yield 'foreground and bold' => ['1;31', 'color:rgba(230,50,50,1);font-weight:bold'];
        yield 'foreground, background and bold' => ['41;31;1', 'color:rgba(230,50,50,1);background-color:rgba(230,50,50,1);font-weight:bold'];
    }

    public function testSeveralColoredTextsAreConverted(): void
    {
        $this->assertSame(
            '<span style="color:rgba(230,50,50,1)">Red</span> and <span style="color:rgba(50,230,50,1)">Green</span>',
            (string) AnsiToHtmlConverter::convert("\033[31mRed\033[39m and \033[32mGreen\033[39m")
        );
    }

    public function testHtmlInTheOutputIsEscaped(): void
    {
        $this->assertSame(
            'Tom &amp; <span style="color:rgba(230,50,50,1)">&lt;b&gt;&quot;Jerry&quot;&lt;/b&gt;</span>',
            (string) AnsiToHtmlConverter::convert("Tom & \033[31m<b>\"Jerry\"</b>\033[39m")
        );
    }

    public function testEmptyOutputStaysEmpty(): void
    {
        $this->assertCount(0, AnsiToHtmlConverter::convert(''));
    }
}
