<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Prognose\Tests;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

#[Group('plugin')]
final class PrognoseCalculatorResultTableTest extends KernelTestCase
{
    public function testRendersPredictionAndPersonalBestActivityLink(): void
    {
        $html = $this->render([[
            'distance' => '5.72 km',
            'prognosis' => '0:35:00',
            'prognosis-pace' => '6:07 min/km',
            'prognosis-vo2max' => '40',
            'diff' => '+ 0:01:00',
            'diff-class' => 'plus',
            'pb' => '0:34:00',
            'pb-pace' => '5:57 min/km',
            'pb-vo2max' => '42',
            'pb-date' => '<14.11.2023>',
            'pb-activity-id' => 51,
        ]], true);

        $this->assertStringContainsString('5.72 km', $html);
        $this->assertStringContainsString('0:34:00', $html);
        $this->assertStringContainsString('<td class="text-success">+ 0:01:00</td>', $html);
        $this->assertStringContainsString('<a class="training" href="/activity/51" rel="51" data-runalyze-close-overlay>&lt;14.11.2023&gt;</a>', $html);
        $this->assertStringNotContainsString('Your input is invalid', $html);
    }

    public function testEscapesOrdinaryTableValues(): void
    {
        $html = $this->render([[
            'distance' => '<script>alert(1)</script>',
            'prognosis' => '-',
            'prognosis-pace' => '-',
            'prognosis-vo2max' => '-',
            'diff' => '-',
            'diff-class' => 'invalid',
            'pb' => '-',
            'pb-pace' => '-',
            'pb-vo2max' => '-',
            'pb-date' => null,
            'pb-activity-id' => null,
        ]], true);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<a ', $html);
    }

    public function testRendersNonbreakingDistanceSpaceWithoutLiteralHtmlEntity(): void
    {
        $html = $this->render([[
            'distance' => "5,000\u{00A0}km",
            'prognosis' => '-',
            'prognosis-pace' => '-',
            'prognosis-vo2max' => '-',
            'diff' => '-',
            'diff-class' => 'minus',
            'pb' => '-',
            'pb-pace' => '-',
            'pb-vo2max' => '-',
            'pb-date' => null,
            'pb-activity-id' => null,
        ]], true);

        $this->assertStringContainsString("5,000\u{00A0}km", $html);
        $this->assertStringNotContainsString('&amp;nbsp;', $html);
        $this->assertStringNotContainsString('&nbsp;', $html);
    }

    public function testRendersInvalidInputInsteadOfResults(): void
    {
        $html = $this->render([], false);

        $this->assertStringContainsString('colspan="9"', $html);
        $this->assertStringContainsString('Your input is invalid', $html);
    }

    /**
     * @param list<array<string, int|string|null>> $prognoses
     */
    private function render(array $prognoses, bool $isValid): string
    {
        return self::getContainer()->get(Environment::class)->render('@Prognose/calculator_result_table.html.twig', [
            'prognoses' => $prognoses,
            'is_valid' => $isValid,
        ]);
    }
}
