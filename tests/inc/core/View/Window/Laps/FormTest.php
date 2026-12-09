<?php

declare(strict_types=1);

namespace Runalyze\View\Window\Laps;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindowOptions;
use Symfony\Component\DomCrawler\Crawler;

final class FormTest extends TestCase
{
    #[DataProvider('submittedOptions')]
    public function testManualSplitOverrideRetainsItsSubmittedState(bool $checked): void
    {
        $previousPost = $_POST;
        $_POST = [
            'calculate-for-splits' => $checked ? '0' : 'on',
            'distance' => '42',
        ];
        ob_start();
        try {
            $form = new Form(new LapWindowOptions(calculateForSplits: $checked), hasHandmadeSplits: true);
            $form->activateHandmadeDifference();
            $form->display('/activity/42/splits-info', 42);
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
            $_POST = $previousPost;
        }

        $page = new Crawler($html);
        $checkbox = $page->filter('input[name="calculate-for-splits"]');
        $this->assertCount(1, $checkbox);
        $this->assertSame('checkbox', $checkbox->attr('type'));
        $this->assertSame($checked, $checkbox->attr('checked') !== null);
        $this->assertSame('', $page->filter('input[name="distance"]')->attr('value'));
        $this->assertCount(1, $page->filter('form#rounds-configurator[data-runalyze-laps-form]'));
        $legend = $page->filter('fieldset > legend[data-runalyze-fieldset-toggle]');
        $this->assertCount(1, $legend);
        $this->assertNull($legend->attr('onclick'));
        $this->assertSame('', $legend->attr('data-runalyze-fieldset-toggle'));
        $this->assertCount(1, $legend->filter('button[type="button"][aria-expanded="true"]'));
        $this->assertSame('rounds-configurator_legend_0', $legend->filter('button')->attr('aria-controls'));
        $this->assertCount(1, $page->filter('input[type="submit"][name="submit-calculated-laps"]'));
        $this->assertCount(1, $page->filter('input[type="submit"][name="submit-manual-laps"]'));
        $this->assertCount(0, $page->filter('script'));
        $this->assertStringNotContainsString('updateButtonVisibility', $html);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function submittedOptions(): iterable
    {
        yield 'unchecked by default' => [false];
        yield 'checked on resubmission' => [true];
    }
}
