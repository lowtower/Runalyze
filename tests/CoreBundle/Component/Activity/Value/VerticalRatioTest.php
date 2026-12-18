<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Value;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\VerticalRatio;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class VerticalRatioTest extends TestCase
{
    public function testStaticFunction(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $this->assertSame('7.9&nbsp;%', VerticalRatio::format(79, true));
            $this->assertEquals('6.8', VerticalRatio::format(68, false));
            $this->assertSame('', VerticalRatio::format(0));
            $this->assertSame('', VerticalRatio::format(-1, false));
        });
    }

    public function testSetter(): void
    {
        $Ratio = new VerticalRatio(new FakeTranslator(), 49);

        $this->assertSame(49, $Ratio->value());
        $this->assertEqualsWithDelta(4.9, $Ratio->inPercent(), PHP_FLOAT_EPSILON);

        $Ratio->set(50);
        $this->assertEqualsWithDelta(5.0, $Ratio->inPercent(), PHP_FLOAT_EPSILON);

        $Ratio->setPercent(5.5);
        $this->assertEqualsWithDelta(5.5, $Ratio->inPercent(), PHP_FLOAT_EPSILON);
        $this->assertSame(55, $Ratio->value());
    }

    public function testSetPercentRoundsInsteadOfTruncating(): void
    {
        $Ratio = new VerticalRatio(new FakeTranslator());
        $Ratio->setPercent(4.97);

        $this->assertSame(50, $Ratio->value());
    }

    public function testSetAcceptsNumericString(): void
    {
        $Ratio = new VerticalRatio(new FakeTranslator());
        $Ratio->set('49');

        $this->assertSame(49, $Ratio->value());
    }

    public function testDefaultConstructorResultsInZeroValue(): void
    {
        $Ratio = new VerticalRatio(new FakeTranslator());

        $this->assertSame(0, $Ratio->value());
        $this->assertEqualsWithDelta(0.0, $Ratio->inPercent(), PHP_FLOAT_EPSILON);
    }

    public function testUnitReturnsPercentSign(): void
    {
        $Ratio = new VerticalRatio(new FakeTranslator(), 49);

        $this->assertSame('%', $Ratio->unit());
    }

    public function testStringReturnsEmptyStringForZeroValue(): void
    {
        $Ratio = new VerticalRatio(new FakeTranslator(), 0);

        $this->assertSame('', $Ratio->string());
        $this->assertSame('', $Ratio->string(false));
    }

    public function testStringReturnsEmptyStringForNegativeValue(): void
    {
        $Ratio = new VerticalRatio(new FakeTranslator(), -15);

        $this->assertSame('', $Ratio->string());
    }

    public function testStringWithoutUnitOmitsPercentSign(): void
    {
        $Ratio = new VerticalRatio(new FakeTranslator(), 79);

        $this->assertSame('7.9', $Ratio->string(false));
    }

    public function testLabelAndUnitUseExplicitTranslatorWithoutRegistry(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = $this->createStub(TranslatorInterface::class);
            $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

            $value = new VerticalRatio($translator, 79);

            $this->assertSame('translated: Vertical ratio', $value->label());
            $this->assertSame('%', $value->unit());
        });
    }
}
