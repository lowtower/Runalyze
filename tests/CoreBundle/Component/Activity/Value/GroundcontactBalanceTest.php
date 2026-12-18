<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Value;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\GroundcontactBalance;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class GroundcontactBalanceTest extends TestCase
{
    public function testStaticFunction(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $this->assertSame('49.5L/50.5R&nbsp;%', GroundcontactBalance::format(4950, true));
            $this->assertSame('49.5L/50.5R', GroundcontactBalance::format(4950, false));
            $this->assertSame('-/-&nbsp;%', GroundcontactBalance::format(0));
            $this->assertSame('-/-', GroundcontactBalance::format(-1, false));
        });
    }

    public function testSetter(): void
    {
        $Balance = new GroundcontactBalance(new FakeTranslator(), 4950);

        $this->assertSame('49.5', $Balance->leftInPercent());
        $this->assertSame('50.5', $Balance->rightInPercent());
        $this->assertSame('49.5L/50.5R&nbsp;%', $Balance->string());
        $this->assertSame('49.5L/50.5R', $Balance->string(false));

        $Balance->set(5000);
        $this->assertSame('50.0', $Balance->leftInPercent());

        $Balance->setPercent(50.5);
        $this->assertSame('50.5', $Balance->leftInPercent());
        $this->assertSame(5050, $Balance->value());
    }

    public function testIsKnown(): void
    {
        $Balance = new GroundcontactBalance(new FakeTranslator(), 0);
        $this->assertFalse($Balance->isKnown());
        $this->assertSame('-/-&nbsp;%', $Balance->string());

        $Balance->set(5050);
        $this->assertTrue($Balance->isKnown());
    }

    public function testLabelAndUnitUseExplicitTranslatorWithoutRegistry(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = $this->createStub(TranslatorInterface::class);
            $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

            $value = new GroundcontactBalance($translator, 4950);

            $this->assertSame('translated: Groundcontact balance', $value->label());
            $this->assertSame('%', $value->unit());
        });
    }
}
