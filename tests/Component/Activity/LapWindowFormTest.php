<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity;

use App\Component\Activity\LapWindowOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;

#[Group('default')]
final class LapWindowFormTest extends KernelTestCase
{
    use RendersPagesTrait;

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
        foreach (['distance', 'manual-distances'] as $name) {
            $this->assertStringContainsString($unit, $page->filter('input[name="' . $name . '"]')->closest('label, div')?->text() ?? '');
        }
        $this->assertCount(1, $page->filter('button[type="submit"][name="submit-calculated-laps"]'));
        $this->assertCount(1, $page->filter('button[type="submit"][name="submit-manual-laps"]'));
        $this->assertCount(0, $page->filter('script'));
        $this->assertSame('42', $page->filter('input[name="id"]')->attr('value'));
        $this->assertCount(1, $page->filter('#rounds table'));
        $this->assertSame('post', $page->filter('form')->attr('method'));
        $this->assertSame('/activity/42/splits-info', $page->filter('form')->attr('action'));
        $this->assertStringContainsString('The total distance of your handmade laps differs from the gps distance.', $page->filter('form')->text());
    }

    public function testHandmadeLapsDisplayHintWithoutMismatchOverride(): void
    {
        $page = $this->render(new LapWindowOptions(), 'km', false);

        $this->assertStringContainsString('Leave lap distances empty to use your handmade laps.', $page->filter('form')->text());
        $this->assertStringNotContainsString('The total distance of your handmade laps differs', $page->filter('form')->text());
        $this->assertCount(0, $page->filter('input[name="calculate-for-splits"]'));
        $this->assertSame('', $page->filter('input[name="distance"]')->attr('value'));
    }

    public function testEmptyFieldsAreRecognizedByTheirPlaceholder(): void
    {
        $fields = $this->render(new LapWindowOptions(), 'km', false)->filter('form input:not([type="hidden"])');

        $this->assertCount(6, $fields);
        $this->assertNotContains('', $fields->extract(['placeholder']));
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

    public function testSortingOptionsKeepInactiveVisibilityAndPreferQueryParameters(): void
    {
        $initial = LapWindowOptions::fromRequest(Request::create('/splits-info'));
        $this->assertSame('default', $initial->sort);
        $this->assertTrue($initial->ascending);
        $this->assertTrue($initial->showInactive);

        $sorted = LapWindowOptions::fromRequest(Request::create('/splits-info?lap-sort=duration&lap-ascending=0&show-inactive-splits=0', 'POST', [
            'lap-sort' => 'pace',
            'lap-ascending' => '1',
        ]));
        $this->assertSame('duration', $sorted->sort);
        $this->assertFalse($sorted->ascending);
        $this->assertFalse($sorted->showInactive);

        $shown = LapWindowOptions::fromRequest(Request::create('/splits-info', 'POST', [
            'lap-sort' => 'duration',
            'show-inactive-splits' => '1',
        ]));
        $this->assertTrue($shown->showInactive);
    }

    private function render(LapWindowOptions $options, string $unit, bool $mismatch): Crawler
    {
        return $this->renderPage('activity/tool/splits_info.html.twig', [
            'title' => 'Laps',
            'action' => '/activity/42/splits-info',
            'activity_id' => 42,
            'options' => $options,
            'distance' => $options->distance ?? '',
            'distance_unit' => $unit,
            'pace_unit' => 'min/km',
            'has_handmade_splits' => true,
            'handmade_laps_differ' => $mismatch,
            'table' => [
                'columns' => [],
                'additional_columns' => [],
                'rows' => [],
                'has_active_and_inactive_laps' => false,
                'average_time' => null,
                'average_pace' => '',
                'number_of_measurements' => 0,
            ],
        ]);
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
