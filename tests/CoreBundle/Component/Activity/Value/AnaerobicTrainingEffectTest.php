<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Value;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\AnaerobicTrainingEffect;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\TrainingEffectLevel;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class AnaerobicTrainingEffectTest extends TestCase
{
    public function testLowerBoundary(): void
    {
        $effect = new AnaerobicTrainingEffect(new FakeTranslator(), 0.0);

        $this->assertEqualsWithDelta(0.0, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testUpperBoundary(): void
    {
        $effect = new AnaerobicTrainingEffect(new FakeTranslator(), 5.0);

        $this->assertEqualsWithDelta(5.0, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testInvalidValueTooSmall(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AnaerobicTrainingEffect(new FakeTranslator(), -0.1);
    }

    public function testInvalidValueTooBig(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AnaerobicTrainingEffect(new FakeTranslator(), 5.1);
    }

    public function testInvalidValueTooSmallAsString(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AnaerobicTrainingEffect(new FakeTranslator(), '-0.1');
    }

    public function testInvalidValueTooBigAsString(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AnaerobicTrainingEffect(new FakeTranslator(), '5.1');
    }

    public function testInvalidValueNonNumeric(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AnaerobicTrainingEffect(new FakeTranslator(), false);
    }

    public function testBooleanTrueIsRejectedWithoutBeingCoercedToOne(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AnaerobicTrainingEffect(new FakeTranslator(), true);
    }

    public function testInvalidValueString(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AnaerobicTrainingEffect(new FakeTranslator(), 'foobar');
    }

    public function testValidValueZero(): void
    {
        $effect = new AnaerobicTrainingEffect(new FakeTranslator(), 0.0);

        $this->assertEqualsWithDelta(0.0, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testValidCommaValue(): void
    {
        $effect = new AnaerobicTrainingEffect(new FakeTranslator(), '3,5');

        $this->assertEqualsWithDelta(3.5, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testValidCommaValueWithSurroundingWhitespace(): void
    {
        $effect = new AnaerobicTrainingEffect(new FakeTranslator(), ' 3,25 ');

        $this->assertEqualsWithDelta(3.25, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testIntegerValueIsAcceptedAsFloat(): void
    {
        $effect = new AnaerobicTrainingEffect(new FakeTranslator(), 3);

        $this->assertEqualsWithDelta(3.0, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testNanValueIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AnaerobicTrainingEffect(new FakeTranslator(), NAN);
    }

    public function testSimpleValue(): void
    {
        $Effect = new AnaerobicTrainingEffect(new FakeTranslator(), 3.1);

        $this->assertTrue($Effect->isKnown());
        $this->assertEqualsWithDelta(3.1, $Effect->value(), PHP_FLOAT_EPSILON);
        $this->assertSame(TrainingEffectLevel::IMPROVING, $Effect->level());

        $this->assertEqualsWithDelta(2.9, $Effect->set(2.9)->value(), PHP_FLOAT_EPSILON);
        $this->assertSame(TrainingEffectLevel::MAINTAINING, $Effect->level());

        $this->assertFalse($Effect->set(null)->isKnown());
    }

    public function testSetReturnsSelfForFluentChaining(): void
    {
        $effect = new AnaerobicTrainingEffect(new FakeTranslator());

        $this->assertSame($effect, $effect->set(1.5));
    }

    public function testFormattingValues(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $this->assertSame('', AnaerobicTrainingEffect::format(null));
            $this->assertEquals('3.1', AnaerobicTrainingEffect::format(3.14));
            $this->assertEquals('5.0', AnaerobicTrainingEffect::format(5.0));
            $this->assertSame('3.5', AnaerobicTrainingEffect::format('3,5'));
            $this->assertSame('0.0', AnaerobicTrainingEffect::format(0.0));
        });
    }

    public function testUnknownValue(): void
    {
        $Effect = new AnaerobicTrainingEffect(new FakeTranslator());

        $this->assertFalse($Effect->isKnown());
        $this->assertSame('', $Effect->string());
        $this->assertSame('', $Effect->shortDescription());
        $this->assertSame('', $Effect->description());
        $this->assertEquals(0, $Effect->numericValue());
        $this->assertNull($Effect->value());
        $this->assertNull($Effect->level());
    }

    public function testNumericValueReturnsStoredValueWhenKnown(): void
    {
        $effect = new AnaerobicTrainingEffect(new FakeTranslator(), 2.7);

        $this->assertEqualsWithDelta(2.7, $effect->numericValue(), PHP_FLOAT_EPSILON);
    }

    public function testLevelDelegatesToTrainingEffectLevel(): void
    {
        $effect = new AnaerobicTrainingEffect(new FakeTranslator(), 3.1);

        $this->assertSame(TrainingEffectLevel::levelFor(3.1), $effect->level());
    }

    public function testShortDescriptionDelegatesToTrainingEffectLevel(): void
    {
        $effect = new AnaerobicTrainingEffect(new FakeTranslator(), 3.1);

        $this->assertSame(TrainingEffectLevel::label($effect->level(), new FakeTranslator()), $effect->shortDescription());
    }

    public function testDescriptionDelegatesToTrainingEffectLevel(): void
    {
        $effect = new AnaerobicTrainingEffect(new FakeTranslator(), 3.1);

        $this->assertSame(TrainingEffectLevel::description($effect->level(), new FakeTranslator()), $effect->description());
    }

    public function testLabelAndUnitUseExplicitTranslatorWithoutRegistry(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = $this->createStub(TranslatorInterface::class);
            $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

            $value = new AnaerobicTrainingEffect($translator, 3.1);

            $this->assertSame('translated: Anaerob Training Effect', $value->label());
            $this->assertSame('', $value->unit());
            $this->assertSame('3.1', $value->string());
            $this->assertSame('translated: Improving Fitness', $value->shortDescription());
            $this->assertSame('translated: Improves your aerobic fitness if repeated as part of your weekly training program.', $value->description());
        });
    }

    public function testStaticFormatRejectsOutOfRangeValueWithoutTranslator(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new LegacyStateFixture()->run(static function (): void {
            AnaerobicTrainingEffect::format(5.1);
        });
    }
}
