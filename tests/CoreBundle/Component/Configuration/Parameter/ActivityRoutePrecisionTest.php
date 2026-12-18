<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityRoutePrecision;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class ActivityRoutePrecisionTest extends TestCase
{
    protected ActivityRoutePrecision $object;

    protected function setUp(): void
    {
        $this->object = new ActivityRoutePrecision(new FakeTranslator());
    }

    public function testDefaultValueIsFive(): void
    {
        $this->assertSame('5', $this->object->value());
    }

    #[DataProvider('validOptionProvider')]
    public function testAllDocumentedOptionsAreAccepted(string $option): void
    {
        $this->object->set($option);

        $this->assertSame($option, $this->object->value());
    }

    /**
     * @return \Iterator<string, array<string>>
     */
    public static function validOptionProvider(): \Iterator
    {
        yield 'every data point' => ['1'];
        yield 'every second data point' => ['2'];
        yield 'every fifth data point' => ['5'];
        yield 'every tenth data point' => ['10'];
        yield 'every twentieth data point' => ['20'];
    }

    public function testUnknownValueFallsBackToDefault(): void
    {
        $this->object->set('10');
        $this->object->set('unknown');

        $this->assertSame('5', $this->object->value());
    }

    public function testOptionsUseInjectedTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $parameter = new ActivityRoutePrecision($translator);

        $this->assertSame([
            '1' => 'translated: every data point',
            '2' => 'translated: every second data point',
            '5' => 'translated: every fifth data point (recommended)',
            '10' => 'translated: every tenth data point',
            '20' => 'translated: every twentieth data point',
        ], $parameter->options());
    }
}
