<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindowForm;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindowOptions;
use Runalyze\Configuration;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Component\DomCrawler\Crawler;

#[Group('default')]
final class LapWindowFormTest extends TestCase
{
    #[DataProvider('submittedOptions')]
    public function testManualSplitOverrideRetainsItsSubmittedState(bool $checked, string $unitSystem, string $unit): void
    {
        $previousPost = $_POST;
        $_POST = [
            'calculate-for-splits' => $checked ? '0' : 'on',
            'distance' => '42',
        ];
        ob_start();
        try {
            new LegacyStateFixture()->run(function () use ($checked, $unitSystem): void {
                $translator = new FakeTranslator();
                $distanceUnit = new DistanceUnitSystem($unitSystem, $translator);
                $form = new LapWindowForm(new LapWindowOptions(calculateForSplits: $checked), true, $translator, $distanceUnit);
                $form->activateHandmadeDifference();
                $form->display('/activity/42/splits-info', 42);

                $this->assertFalse(TranslatorRegistry::has());
                $this->assertSame([], new ReflectionProperty(Configuration::class, 'Categories')->getValue());
            });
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
        $this->assertSame($unit, $page->filter('label.input-unit[for="distance"]')->text());
        $this->assertSame($unit, $page->filter('label.input-unit[for="manual-distances"]')->text());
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

    public function testHandmadeLapsDisplayHintWithoutMismatchOverride(): void
    {
        ob_start();
        try {
            new LegacyStateFixture()->run(function (): void {
                $translator = new FakeTranslator();
                $distanceUnit = new DistanceUnitSystem(DistanceUnitSystem::METRIC, $translator);
                $form = new LapWindowForm(new LapWindowOptions(), true, $translator, $distanceUnit);
                $form->activateHandmadeInfo();
                $form->display('/activity/42/splits-info', 42);

                $this->assertFalse(TranslatorRegistry::has());
                $this->assertSame([], new ReflectionProperty(Configuration::class, 'Categories')->getValue());
            });
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $page = new Crawler($html);
        $this->assertStringContainsString('Leave lap distances empty to use your handmade laps.', $page->filter('fieldset')->text());
        $this->assertStringNotContainsString('The total distance of your handmade laps differs from the gps distance.', $html);
        $this->assertCount(0, $page->filter('input[name="calculate-for-splits"]'));
        $this->assertSame('', $page->filter('input[name="distance"]')->attr('value'));
    }

    /**
     * @return iterable<string, array{bool, string, string}>
     */
    public static function submittedOptions(): iterable
    {
        yield 'unchecked metric' => [false, DistanceUnitSystem::METRIC, 'km'];
        yield 'checked metric' => [true, DistanceUnitSystem::METRIC, 'km'];
        yield 'unchecked imperial' => [false, DistanceUnitSystem::IMPERIAL, 'mi'];
        yield 'checked imperial' => [true, DistanceUnitSystem::IMPERIAL, 'mi'];
    }
}
