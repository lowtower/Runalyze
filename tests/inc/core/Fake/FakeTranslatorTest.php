<?php

declare(strict_types=1);

namespace Runalyze\Tests\Fake;

use PHPUnit\Framework\TestCase;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class FakeTranslatorTest extends TestCase
{
    public function testUsesEnglishLocaleAndReturnsUntranslatedMessages(): void
    {
        $translator = new FakeTranslator();

        $this->assertSame('en', $translator->getLocale());
        $this->assertSame('Pace', $translator->trans('Pace'));
    }

    public function testReplacesDelimitedPlaceholders(): void
    {
        $translator = new FakeTranslator();

        $this->assertSame('Runner: 0 km', $translator->trans('%name%: %distance% km', [
            '%name%' => 'Runner',
            '%distance%' => 0,
        ]));
    }

    public function testSelectsSingularMessageAndReplacesParameters(): void
    {
        $translator = new FakeTranslator();

        $this->assertSame('1 day of running since 01.12.2026', $translator->trans(
            '%count% day of running since %date%|%count% days of running since %date%',
            [
                '%count%' => 1,
                '%date%' => '01.12.2026',
            ]
        ));
    }

    public function testSelectsPluralMessageAndReplacesParameters(): void
    {
        $translator = new FakeTranslator();

        $this->assertSame('2 days of running since 01.12.2026', $translator->trans(
            '%count% day of running since %date%|%count% days of running since %date%',
            [
                '%count%' => 2,
                '%date%' => '01.12.2026',
            ]
        ));
    }
}
