<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindowOptions;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;

#[Group('default')]
final class LapWindowFormTest extends TestCase
{
    use RendersTemplatesTrait;

    #[DataProvider('submittedOptions')]
    public function testManualSplitOverrideRetainsItsSubmittedState(bool $checked, string $unit): void
    {
        $options = new LapWindowOptions(calculateForSplits: $checked);
        $page = $this->render($options, $unit, true);
        $checkbox = $page->filter('input[name="calculate-for-splits"]');
        $this->assertCount(1, $checkbox);
        $this->assertSame('checkbox', $checkbox->attr('type'));
        $this->assertSame($checked, $checkbox->attr('checked') !== null);
        $this->assertSame('', $page->filter('input[name="distance"]')->attr('value'));
        $this->assertSame($unit, $page->filter('label.input-unit[for="distance"]')->text());
        $this->assertSame($unit, $page->filter('label.input-unit[for="manual-distances"]')->text());
        $this->assertCount(1, $page->filter('form#rounds-configurator[data-runalyze-laps-form]'));
        $legend = $page->filter('form fieldset > legend[data-runalyze-fieldset-toggle]');
        $this->assertCount(1, $legend);
        $this->assertNull($legend->attr('onclick'));
        $this->assertSame('', $legend->attr('data-runalyze-fieldset-toggle'));
        $this->assertCount(1, $legend->filter('button[type="button"][aria-expanded="true"]'));
        $this->assertSame('rounds-configurator_legend_0', $legend->filter('button')->attr('aria-controls'));
        $this->assertCount(1, $page->filter('input[type="submit"][name="submit-calculated-laps"]'));
        $this->assertCount(1, $page->filter('input[type="submit"][name="submit-manual-laps"]'));
        $this->assertCount(0, $page->filter('script'));
        $this->assertSame('42', $page->filter('input[name="id"]')->attr('value'));
        $this->assertCount(1, $page->filter('#rounds > legend button[aria-controls="rounds"]'));
        $this->assertSame('post', $page->filter('form')->attr('method'));
        $this->assertSame('/activity/42/splits-info', $page->filter('form')->attr('action'));
        $this->assertCount(1, $page->filter('fieldset .warning'));
        $this->assertStringNotContainsString('updateButtonVisibility', $page->html());
    }

    public function testHandmadeLapsDisplayHintWithoutMismatchOverride(): void
    {
        $page = $this->render(new LapWindowOptions(), 'km', false);

        $this->assertStringContainsString('Leave lap distances empty to use your handmade laps.', $page->filter('form fieldset')->text());
        $this->assertCount(0, $page->filter('fieldset .warning'));
        $this->assertCount(0, $page->filter('input[name="calculate-for-splits"]'));
        $this->assertSame('', $page->filter('input[name="distance"]')->attr('value'));
    }

    public function testSubmittedFieldsRoundTripThroughTheRequestAndEscapedTemplate(): void
    {
        $fields = [
            'distance' => '1,5',
            'time' => '00:08:00',
            'manual-distances' => '+0.4, 0.8',
            'manual-times' => '"><script>alert(1)</script>',
            'demanded-time' => '00:05:00',
            'demanded-pace' => '4:30',
        ];
        $options = LapWindowOptions::fromRequest(Request::create('/splits-info', 'POST', $fields));
        $page = $this->render($options, 'km', false);
        $fields['distance'] = '1.5';

        foreach ($fields as $name => $value) {
            $this->assertSame($value, $page->filter('input[name="' . $name . '"]')->attr('value'));
        }

        $this->assertCount(0, $page->filter('script'));
    }

    private function render(LapWindowOptions $options, string $unit, bool $mismatch): Crawler
    {
        return new Crawler($this->renderTemplate('activity/tool/splits_info.html.twig', [
            'title' => 'Laps',
            'action' => '/activity/42/splits-info',
            'activity_id' => 42,
            'options' => $options,
            'distance' => $options->distance ?? '',
            'distance_unit' => $unit,
            'pace_unit' => '/km',
            'has_handmade_splits' => true,
            'handmade_laps_differ' => $mismatch,
            'table' => [
                'columns' => [],
                'additional_columns' => [],
                'rows' => [],
                'has_active_and_inactive_laps' => false,
                'show_intensity' => false,
                'has_demanded_time' => false,
                'has_demanded_pace' => false,
                'average_time' => null,
                'average_pace' => '',
                'number_of_measurements' => 0,
            ],
        ]));
    }

    /**
     * @return iterable<string, array{bool, string}>
     */
    public static function submittedOptions(): iterable
    {
        yield 'unchecked metric' => [false, 'km'];
        yield 'checked metric' => [true, 'km'];
        yield 'unchecked imperial' => [false, 'mi'];
        yield 'checked imperial' => [true, 'mi'];
    }
}
