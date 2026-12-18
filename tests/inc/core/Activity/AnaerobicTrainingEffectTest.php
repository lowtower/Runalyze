<?php

declare(strict_types=1);

namespace Runalyze\Activity;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class AnaerobicTrainingEffectTest extends TestCase
{
    public function testLowerBoundary(): void
    {
        $effect = new AnaerobicTrainingEffect(0.0, new FakeTranslator());

        $this->assertEqualsWithDelta(0.0, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testUpperBoundary(): void
    {
        $effect = new AnaerobicTrainingEffect(5.0, new FakeTranslator());

        $this->assertEqualsWithDelta(5.0, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testInvalidValueTooSmall(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AnaerobicTrainingEffect(-0.1, new FakeTranslator());
    }

    public function testInvalidValueTooBig(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AnaerobicTrainingEffect(5.1, new FakeTranslator());
    }

    public function testInvalidValueTooSmallAsString(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AnaerobicTrainingEffect('-0.1', new FakeTranslator());
    }

    public function testInvalidValueTooBigAsString(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AnaerobicTrainingEffect('5.1', new FakeTranslator());
    }

    public function testInvalidValueNonNumeric(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AnaerobicTrainingEffect(false, new FakeTranslator());
    }

    public function testBooleanTrueIsRejectedWithoutBeingCoercedToOne(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AnaerobicTrainingEffect(true, new FakeTranslator());
    }

    public function testInvalidValueString(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AnaerobicTrainingEffect('foobar', new FakeTranslator());
    }

    public function testValidValueZero(): void
    {
        $effect = new AnaerobicTrainingEffect(0.0, new FakeTranslator());

        $this->assertEqualsWithDelta(0.0, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testValidCommaValue(): void
    {
        $effect = new AnaerobicTrainingEffect('3,5', new FakeTranslator());

        $this->assertEqualsWithDelta(3.5, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testValidCommaValueWithSurroundingWhitespace(): void
    {
        $effect = new AnaerobicTrainingEffect(' 3,25 ', new FakeTranslator());

        $this->assertEqualsWithDelta(3.25, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testIntegerValueIsAcceptedAsFloat(): void
    {
        $effect = new AnaerobicTrainingEffect(3, new FakeTranslator());

        $this->assertEqualsWithDelta(3.0, $effect->value(), PHP_FLOAT_EPSILON);
    }

    public function testNanValueIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AnaerobicTrainingEffect(NAN, new FakeTranslator());
    }

    public function testSimpleValue(): void
    {
        $Effect = new AnaerobicTrainingEffect(3.1, new FakeTranslator());

        $this->assertTrue($Effect->isKnown());
        $this->assertEqualsWithDelta(3.1, $Effect->value(), PHP_FLOAT_EPSILON);
        $this->assertSame(TrainingEffectLevel::IMPROVING, $Effect->level());

        $this->assertEqualsWithDelta(2.9, $Effect->set(2.9)->value(), PHP_FLOAT_EPSILON);
        $this->assertSame(TrainingEffectLevel::MAINTAINING, $Effect->level());

        $this->assertFalse($Effect->set(null)->isKnown());
    }

    public function testSetReturnsSelfForFluentChaining(): void
    {
        $effect = new AnaerobicTrainingEffect(translator: new FakeTranslator());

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
        $Effect = new AnaerobicTrainingEffect(translator: new FakeTranslator());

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
        $effect = new AnaerobicTrainingEffect(2.7, new FakeTranslator());

        $this->assertEqualsWithDelta(2.7, $effect->numericValue(), PHP_FLOAT_EPSILON);
    }

    public function testLevelDelegatesToTrainingEffectLevel(): void
    {
        $effect = new AnaerobicTrainingEffect(3.1, new FakeTranslator());

        $this->assertSame(TrainingEffectLevel::levelFor(3.1), $effect->level());
    }

    public function testShortDescriptionDelegatesToTrainingEffectLevel(): void
    {
        $effect = new AnaerobicTrainingEffect(3.1, new FakeTranslator());

        $this->assertSame(TrainingEffectLevel::label($effect->level(), new FakeTranslator()), $effect->shortDescription());
    }

    public function testDescriptionDelegatesToTrainingEffectLevel(): void
    {
        $effect = new AnaerobicTrainingEffect(3.1, new FakeTranslator());

        $this->assertSame(TrainingEffectLevel::description($effect->level(), new FakeTranslator()), $effect->description());
    }

    public function testLabelAndUnitUseExplicitTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $value = new AnaerobicTrainingEffect(3.1, $translator);

        $this->assertSame('translated: Anaerob Training Effect', $value->label());
        $this->assertSame('', $value->unit());
        $this->assertSame('3.1', $value->string());
        $this->assertSame('translated: Improving Fitness', $value->shortDescription());
        $this->assertSame('translated: Improves your aerobic fitness if repeated as part of your weekly training program.', $value->description());
    }

    public function testStaticFormatRejectsOutOfRangeValueWithoutTranslator(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LegacyStateFixture()->run(static function (): void {
            AnaerobicTrainingEffect::format(5.1);
        });
    }
}
