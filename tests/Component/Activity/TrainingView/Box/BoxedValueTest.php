<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\TrainingView\Box;

use App\Component\Activity\TrainingView\Box\BoxedValue;
use App\Tests\Component\Activity\RendersApplicationTemplatesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Markup;

#[Group('requiresKernel')]
final class BoxedValueTest extends KernelTestCase
{
    use RendersApplicationTemplatesTrait;

    public function testValueHasUnitLabelAndGlossaryLink(): void
    {
        $box = $this->render(new BoxedValue('42', 'km', 'Total distance', '', 'distance-glossary'));

        $this->assertSame('Total distance', $box->filter('dt > span')->text());
        $this->assertSame('42 km', $box->filter('dd')->text());
        $this->assertSame('Glossary: Total distance', $box->filter('dt > a.window[href="glossary/distance-glossary"]')->text());
    }

    public function testValueWithoutGlossaryHasNoLink(): void
    {
        $this->assertCount(0, $this->render(new BoxedValue('42', 'km', 'Total distance'))->filter('a'));
    }

    public function testIconBelongsToTheValue(): void
    {
        $this->assertCount(1, $this->render(new BoxedValue('10', '', '', '<i class="my-icon"></i>'))->filter('dd i.my-icon'));
    }

    public function testTextsAreEscapedUnlessTheyAreMarkup(): void
    {
        $box = $this->render(new BoxedValue('<b>value</b>', '<b>unit</b>', '<b>info</b>'));

        $this->assertCount(0, $box->filter('b'));
        $this->assertStringContainsString('<b>value</b>', $box->filter('dd')->text());
        $this->assertSame('<b>info</b>', $box->filter('dt')->text());
        $this->assertCount(1, $this->render(new BoxedValue('45', '', new Markup('VO<sub>2</sub>max', 'UTF-8')))->filter('dt sub'));
    }

    public function testListOfTextsCanHaveLinks(): void
    {
        $box = $this->render(new BoxedValue([
            [
                'text' => 'Shoes & <b>socks</b>',
                'url' => 'my/search?get=true&equipmentid=1',
            ],
            [
                'text' => 'Watch',
                'url' => null,
            ],
        ]));
        $links = $box->filter('dd a.window[data-size="big"]');

        $this->assertSame('Shoes & <b>socks</b>, Watch', $box->filter('dd')->text());
        $this->assertSame(['my/search?get=true&equipmentid=1'], $links->extract(['href']));
        $this->assertSame('Shoes & <b>socks</b>', $links->text());
    }

    public function testLongTextsUseTheFullWidth(): void
    {
        $value = new BoxedValue('Road shoes');

        $this->assertCount(0, $this->render($value)->filter('div.col-span-full'));

        $value->useFullWidth();

        $this->assertCount(1, $this->render($value)->filter('div.col-span-full'));
    }

    /**
     * @param string|list<array{text: string, url: string|null}> $value
     */
    #[TestWith(['', true])]
    #[TestWith(['-', true])]
    #[TestWith([[], true])]
    #[TestWith(['0:30', false])]
    public function testMissingValuesAreEmpty(string|array $value, bool $isEmpty): void
    {
        $this->assertSame($isEmpty, new BoxedValue($value)->isEmpty());
    }

    private function render(BoxedValue $value): Crawler
    {
        return new Crawler('<body>' . $this->renderTemplate('activity/training_view/boxed_value.html.twig', $value->templateData()) . '</body>');
    }

    /**
     * @return iterable<string, array{float|int|string|null, string}>
     */
    public static function provideValues(): iterable
    {
        yield 'null' => [null, '-'];
        yield 'empty string' => ['', '-'];
        yield 'integer zero' => [0, '-'];
        yield 'float zero' => [0.0, '-'];
        yield 'formatted zero' => ['0.0', '-'];
        yield 'integer' => [-5, '-5'];
        yield 'float' => [1.5, '1.5'];
        yield 'text' => ['1:30', '1:30'];
    }

    #[DataProvider('provideValues')]
    public function testMissingValuesAndZeroAreShownAsDash(float|int|string|null $value, string $expected): void
    {
        $this->assertSame($expected, BoxedValue::valueOrDash($value));
    }
}
