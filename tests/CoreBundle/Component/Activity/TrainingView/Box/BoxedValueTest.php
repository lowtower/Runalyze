<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\TrainingView\Box;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box\BoxedValue;

#[Group('default')]
final class BoxedValueTest extends TestCase
{
    public function testGetCodeForEmptyValueHasNoIconUnitOrInfo(): void
    {
        $Value = new BoxedValue();

        $this->assertSame(
            '<div class="boxed-value-container"><div class="boxed-value"></div></div>',
            $Value->getCode()
        );
    }

    public function testGetCodeIncludesUnitAndInfoWithGlossaryLink(): void
    {
        $Value = new BoxedValue('42', 'km', 'Distance', '', 'distance-glossary');

        $this->assertSame(
            '<div class="boxed-value-container">'
            . '<div class="boxed-value">42 <div class="boxed-value-unit">km</div></div>'
            . '<div class="boxed-value-info">'
            . '<a class="window left" href="glossary/distance-glossary"><i class="fa far fa-question-circle"></i></a>'
            . 'Distance</div></div>',
            $Value->getCode()
        );
    }

    public function testGetCodeSwitchesContainerClassWhenIconIsSet(): void
    {
        $Value = new BoxedValue('10', '', '', '<i class="my-icon"></i>');

        $this->assertSame(
            '<div class="boxed-value-container with-icon"><i class="my-icon"></i><div class="boxed-value">10</div></div>',
            $Value->getCode()
        );
    }

    public function testGetCodeWrapsInFloatingBlockWithWidthClass(): void
    {
        $Value = new BoxedValue('5');
        $Value->defineAsFloatingBlock('w50');

        $this->assertSame(
            '<div class="boxed-value-outer w50"><div class="boxed-value-container"><div class="boxed-value">5</div></div></div>',
            $Value->getCode()
        );
    }

    public function testGetCodeWrapsInFloatingBlockWithFixedWidthForTwoBlocks(): void
    {
        $Value = new BoxedValue('5');
        $Value->defineAsFloatingBlockWithFixedWidth(2);

        $this->assertSame(
            '<div class="boxed-value-outer" style="width:50%;"><div class="boxed-value-container"><div class="boxed-value">5</div></div></div>',
            $Value->getCode()
        );
    }

    public function testDefineAsFloatingBlockWithFixedWidthRoundsToTwoDecimalsForThreeBlocks(): void
    {
        $Value = new BoxedValue('5');
        $Value->defineAsFloatingBlockWithFixedWidth(3);

        $this->assertStringContainsString('width:33.33%;', $Value->getCode());
    }

    public function testAddClassAppendsSingleClassWithLeadingSpace(): void
    {
        $Value = new BoxedValue('5');
        $Value->addClass('colored-orange');

        $this->assertSame(
            '<div class="boxed-value-container colored-orange"><div class="boxed-value">5</div></div>',
            $Value->getCode()
        );
    }

    public function testAddClassCalledTwiceSeparatesClassesWithSpace(): void
    {
        $Value = new BoxedValue('5');
        $Value->addClass('foo');
        $Value->addClass('bar');

        $this->assertSame(
            '<div class="boxed-value-container foo bar"><div class="boxed-value">5</div></div>',
            $Value->getCode()
        );
    }

    public function testGetWrappedValuesSurroundsGivenHtmlInContainerDiv(): void
    {
        $this->assertSame(
            '<div class="boxed-values">XYZ</div>',
            BoxedValue::getWrappedValues('XYZ')
        );
    }

    public function testTemplateDataRetainsFloatingWidthClassesAndContent(): void
    {
        $box = new BoxedValue('42', 'km', 'Distance', '<i class="my-icon"></i>', 'distance-glossary');
        $box->defineAsFloatingBlockWithFixedWidth(3);
        $box->addClass('colored-orange');

        $this->assertSame([
            'floating' => true,
            'floating_class' => '',
            'floating_width' => '33.33%',
            'class' => 'boxed-value-container with-icon colored-orange',
            'icon' => '<i class="my-icon"></i>',
            'value' => '42',
            'unit' => 'km',
            'info' => 'Distance',
            'glossary' => 'distance-glossary',
        ], $box->templateData());
    }

    public function testDisplayEchoesGetCode(): void
    {
        $Value = new BoxedValue('7');

        $this->expectOutputString($Value->getCode());
        $Value->display();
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
