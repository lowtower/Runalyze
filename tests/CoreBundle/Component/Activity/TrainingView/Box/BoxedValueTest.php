<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\TrainingView\Box;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box\BoxedValue;
use Runalyze\Bundle\CoreBundle\Tests\Component\Activity\RendersTemplatesTrait;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Markup;

#[Group('default')]
final class BoxedValueTest extends TestCase
{
    use RendersTemplatesTrait;

    public function testEmptyValueHasNoIconUnitOrInfo(): void
    {
        $box = $this->render(new BoxedValue());

        $this->assertCount(1, $box->filter('body > .boxed-value-container > .boxed-value'));
        $this->assertCount(0, $box->filter('.boxed-value-outer, .with-icon, .boxed-value-unit, .boxed-value-info'));
        $this->assertSame('', $box->text());
    }

    public function testUnitAndInfoWithGlossaryLinkAreShown(): void
    {
        $box = $this->render(new BoxedValue('42', 'km', 'Total distance', '', 'distance-glossary'));

        $this->assertSame('42 <div class="boxed-value-unit">km</div>', $box->filter('.boxed-value')->html());
        $this->assertSame("Total\u{A0}distance", $box->filter('.boxed-value-info')->text());
        $this->assertCount(1, $box->filter('.boxed-value-info > a.window.left[href="glossary/distance-glossary"]'));
    }

    public function testIconIsShownInFrontOfTheValue(): void
    {
        $box = $this->render(new BoxedValue('10', '', '', '<i class="my-icon"></i>'));

        $this->assertCount(1, $box->filter('.boxed-value-container.with-icon > i.my-icon + .boxed-value'));
    }

    public function testTextsAreEscapedUnlessTheyAreMarkup(): void
    {
        $box = $this->render(new BoxedValue('<b>value</b>', '<b>unit</b>', '<b>info</b>'));

        $this->assertCount(0, $box->filter('b'));
        $this->assertStringContainsString('<b>value</b>', $box->filter('.boxed-value')->text());
        $this->assertSame('<b>info</b>', $box->filter('.boxed-value-info')->text());
        $this->assertCount(1, $this->render(new BoxedValue('45', '', new Markup('VO<sub>2</sub>max', 'UTF-8')))->filter('.boxed-value-info > sub'));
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
        $links = $box->filter('.boxed-value a.window[data-size="big"]');

        $this->assertSame('Shoes & <b>socks</b>, Watch', $box->filter('.boxed-value')->text());
        $this->assertSame(['my/search?get=true&equipmentid=1'], $links->extract(['href']));
        $this->assertSame('Shoes & <b>socks</b>', $links->text());
    }

    public function testFloatingBlockHasAWidthClass(): void
    {
        $value = new BoxedValue('5');
        $value->defineAsFloatingBlock('w100 flexible-height');

        $this->assertCount(1, $this->render($value)->filter('.boxed-value-outer.w100.flexible-height:not([style]) > .boxed-value-container'));
    }

    #[TestWith([2, 'width:50%;'])]
    #[TestWith([3, 'width:33.33%;'])]
    public function testFloatingBlocksCanShareTheWidth(int $numberOfBlocks, string $style): void
    {
        $value = new BoxedValue('5');
        $value->defineAsFloatingBlockWithFixedWidth($numberOfBlocks);

        $this->assertSame($style, $this->render($value)->filter('.boxed-value-outer')->attr('style'));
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
