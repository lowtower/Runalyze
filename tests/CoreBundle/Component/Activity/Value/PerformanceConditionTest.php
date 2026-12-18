<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Value;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\PerformanceCondition;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class PerformanceConditionTest extends TestCase
{
    public function testFormattingValues(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $this->assertSame('', PerformanceCondition::format(null));
            $this->assertEquals('+2', PerformanceCondition::format(102));
            $this->assertSame('&plusmn;0', PerformanceCondition::format(100));
            $this->assertEquals('-3', PerformanceCondition::format(97));
            $this->assertSame('', PerformanceCondition::format(PerformanceCondition::LOWER_LIMIT - 1));
            $this->assertSame('', PerformanceCondition::format(PerformanceCondition::UPPER_LIMIT + 1));
        });
    }

    public function testUnknownValue(): void
    {
        $Condition = new PerformanceCondition(new FakeTranslator());

        $this->assertFalse($Condition->isKnown());
        $this->assertSame('', $Condition->string());
        $this->assertNull($Condition->value());
    }

    public function testThatInvalidValuesAreTreatedAsUnknown(): void
    {
        $Condition = new PerformanceCondition(new FakeTranslator());

        $this->assertNull($Condition->set(PerformanceCondition::LOWER_LIMIT - 1)->value());
        $this->assertNotNull($Condition->set(PerformanceCondition::LOWER_LIMIT)->value());
        $this->assertNotNull($Condition->set(PerformanceCondition::UPPER_LIMIT)->value());
        $this->assertNull($Condition->set(PerformanceCondition::UPPER_LIMIT + 1)->value());
    }

    public function testLabelAndUnitUseExplicitTranslatorWithoutRegistry(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = $this->createStub(TranslatorInterface::class);
            $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

            $value = new PerformanceCondition($translator, 100);

            $this->assertSame('translated: Performance condition', $value->label());
            $this->assertSame('', $value->unit());
            $this->assertSame('translated: PC', $value->shortLabel());
            $this->assertSame('&plusmn;0', $value->string());
            $this->assertSame('+2', $value->set(102)->string());
            $this->assertSame('-3', $value->set(97)->string());
        });
    }
}
