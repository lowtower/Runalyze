<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\PaceAxisType;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class PaceAxisTypeTest extends TestCase
{
    private PaceAxisType $type;

    protected function setUp(): void
    {
        $this->type = new PaceAxisType(new FakeTranslator());
    }

    public function testDefaultValueIsAsSpeed(): void
    {
        $this->assertSame(PaceAxisType::AS_SPEED, $this->type->value());
    }

    public function testAllDocumentedOptionsAreAccepted(): void
    {
        foreach ([PaceAxisType::LINEAR, PaceAxisType::REVERSE, PaceAxisType::AS_SPEED] as $option) {
            $this->type->set($option);

            $this->assertSame($option, $this->type->value());
        }
    }

    public function testOptionsContainAllThreeChoices(): void
    {
        $this->assertSame([PaceAxisType::LINEAR, PaceAxisType::REVERSE, PaceAxisType::AS_SPEED], array_keys($this->type->options()));
    }

    public function testUnknownValueFallsBackToDefault(): void
    {
        $this->type->set(PaceAxisType::LINEAR);
        $this->type->set('unknown');

        $this->assertSame(PaceAxisType::AS_SPEED, $this->type->value());
    }

    public function testOptionsUseInjectedTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $parameter = new PaceAxisType($translator);

        $this->assertSame([
            PaceAxisType::LINEAR => 'translated: linear',
            PaceAxisType::REVERSE => 'translated: reversed linear',
            PaceAxisType::AS_SPEED => 'translated: as speed',
        ], $parameter->options());
    }
}
