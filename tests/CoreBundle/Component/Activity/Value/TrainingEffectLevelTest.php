<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Value;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\TrainingEffectLevel;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Symfony\Contracts\Translation\TranslatorInterface;
use TypeError;

#[Group('default')]
final class TrainingEffectLevelTest extends TestCase
{
    public function testInvalidLevelTooSmall(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TrainingEffectLevel::levelFor(0.9);
    }

    public function testInvalidLevelTooBig(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TrainingEffectLevel::levelFor(5.1);
    }

    public function testInvalidLevelNonNumeric(): void
    {
        $this->expectException(TypeError::class);
        // @phpstan-ignore argument.type (Intentionally invalid input to verify runtime validation.)
        TrainingEffectLevel::levelFor(false);
    }

    public function testInvalidLevelString(): void
    {
        $this->expectException(TypeError::class);
        // @phpstan-ignore argument.type (Intentionally invalid input to verify runtime validation.)
        TrainingEffectLevel::levelFor('foobar');
    }

    public function testValidLevels(): void
    {
        $this->assertSame(TrainingEffectLevel::EASY, TrainingEffectLevel::levelFor(1.0));
        $this->assertSame(TrainingEffectLevel::EASY, TrainingEffectLevel::levelFor(1.9));
        $this->assertSame(TrainingEffectLevel::MAINTAINING, TrainingEffectLevel::levelFor(2.0));
        $this->assertSame(TrainingEffectLevel::MAINTAINING, TrainingEffectLevel::levelFor(2.9));
        $this->assertSame(TrainingEffectLevel::IMPROVING, TrainingEffectLevel::levelFor(3.0));
        $this->assertSame(TrainingEffectLevel::IMPROVING, TrainingEffectLevel::levelFor(3.9));
        $this->assertSame(TrainingEffectLevel::HIGHLY_IMPROVING, TrainingEffectLevel::levelFor(4.0));
        $this->assertSame(TrainingEffectLevel::HIGHLY_IMPROVING, TrainingEffectLevel::levelFor(4.9));
        $this->assertSame(TrainingEffectLevel::OVERREACHING, TrainingEffectLevel::levelFor(5.0));
    }

    public function testLabelForInvalidLevel(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TrainingEffectLevel::label(0, new FakeTranslator());
    }

    public function testDescriptionForInvalidLevel(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TrainingEffectLevel::description(TrainingEffectLevel::OVERREACHING + 1, new FakeTranslator());
    }

    public function testThatLabelAndDescriptionAreDefinedForAllLevelsWithoutRegistry(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = $this->createStub(TranslatorInterface::class);
            $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

            $labels = [
                TrainingEffectLevel::EASY => 'Easy',
                TrainingEffectLevel::MAINTAINING => 'Maintaining workout',
                TrainingEffectLevel::IMPROVING => 'Improving Fitness',
                TrainingEffectLevel::HIGHLY_IMPROVING => 'Highly Improving',
                TrainingEffectLevel::OVERREACHING => 'Overreaching',
            ];
            $descriptions = [
                TrainingEffectLevel::EASY => 'Helps recovery (short activities). Improves endurance with longer activities (more than 40 minutes).',
                TrainingEffectLevel::MAINTAINING => 'Maintains your aerobic fitness.',
                TrainingEffectLevel::IMPROVING => 'Improves your aerobic fitness if repeated as part of your weekly training program.',
                TrainingEffectLevel::HIGHLY_IMPROVING => 'Highly improves your aerobic fitness if repeated 1-2 times per week with adequate recovery time.',
                TrainingEffectLevel::OVERREACHING => 'Causes temporary overload with high improvement. Train up to this number with extreme care. Requires additional recovery days.',
            ];

            foreach (TrainingEffectLevel::getEnum() as $level) {
                $this->assertSame('translated: ' . $labels[$level], TrainingEffectLevel::label($level, $translator));
                $this->assertSame('translated: ' . $descriptions[$level], TrainingEffectLevel::description($level, $translator));
            }
        });
    }
}
