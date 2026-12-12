<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration;

use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Parameter\Application\ActivityPlotMode;
use Runalyze\Parameter\Application\ActivityRoutePrivacy;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\TranslatorRegistry;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class RunalyzeConfigurationListTest extends \PHPUnit\Framework\TestCase
{
    public function testConstructorLoadsDefaultConfiguration(): void
    {
        $config = new RunalyzeConfigurationList(new FakeTranslator());

        $this->assertSame('metric', $config->get('general.DISTANCE_UNIT_SYSTEM'));
        $this->assertSame('kg', $config->get('general.WEIGHT_UNIT'));
    }

    public function testConfigurationAndLegacyCategoryAccessWithoutRegisteredTranslator(): void
    {
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
            $config = new RunalyzeConfigurationList(new FakeTranslator(), [
                'activity-form.TRAINING_LOAD_WEATHER' => 'false',
                'activity-view.ELEVATION_TRESHOLD' => '7',
                'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            ]);

            $this->assertFalse($config->getActivityForm()->isAutomaticWeatherForecastActivated());
            $this->assertFalse($config->getActivityForm()->getLegacyCategory()->loadWeather());
            $this->assertSame(7, $config->getActivityView()->getElevationCalculationThreshold());
            $this->assertSame('imperial', $config->get('general.DISTANCE_UNIT_SYSTEM'));
            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $property->setValue(null, $originalTranslator);
        }
    }

    public function testActivityPresentationPreferencesAreAccountSpecific(): void
    {
        $translator = new FakeTranslator();
        $owner = new RunalyzeConfigurationList($translator, [
            'activity-view.TRAINING_MAP_SHOW_FIRST' => 'true',
            'activity-view.TRAINING_PLOT_MODE' => ActivityPlotMode::PACE_HR_ELEVATION,
            'privacy.TRAINING_MAP_PUBLIC_MODE' => ActivityRoutePrivacy::RACE,
        ]);
        $viewer = new RunalyzeConfigurationList($translator);

        $this->assertTrue($owner->getActivityView()->showMapFirst());
        $this->assertTrue($owner->getActivityView()->getPlotMode()->showCollection());
        $this->assertTrue($owner->getPrivacy()->getRoutePrivacy()->showRace());
        $this->assertFalse($viewer->getActivityView()->showMapFirst());
        $this->assertTrue($viewer->getActivityView()->getPlotMode()->showSeperated());
        $this->assertTrue($viewer->getPrivacy()->getRoutePrivacy()->showAlways());

        $owner->set('activity-view.TRAINING_PLOT_MODE', ActivityPlotMode::PACE_HR);
        $owner->set('privacy.TRAINING_MAP_PUBLIC_MODE', ActivityRoutePrivacy::NEVER);

        $this->assertTrue($owner->getActivityView()->getPlotMode()->showPaceAndHR());
        $this->assertTrue($owner->getPrivacy()->getRoutePrivacy()->showNever());

        $owner->set('activity-view.TRAINING_PLOT_MODE', 'unknown');
        $owner->set('privacy.TRAINING_MAP_PUBLIC_MODE', 'unknown');

        $this->assertTrue($owner->getActivityView()->getPlotMode()->showSeperated());
        $this->assertTrue($owner->getPrivacy()->getRoutePrivacy()->showAlways());
    }

    public function testBrowserPreferencesAndWeekStartUseTheAccountConfiguration(): void
    {
        $translator = new FakeTranslator();
        $defaults = new RunalyzeConfigurationList($translator);
        $account = new RunalyzeConfigurationList($translator, [
            'data-browser.DB_DISPLAY_MODE' => 'month',
            'data-browser.DB_SHOW_DATASET_LABELS' => 'false',
            'data-browser.DB_SHOW_CREATELINK_FOR_DAYS' => 'true',
            'data-browser.DB_SHOW_ACTIVE_DAYS_ONLY' => 'true',
            'data-browser.DB_REVERSE_MODE' => 'true',
            'general.WEEK_START' => '0',
        ]);

        $this->assertFalse($defaults->getDataBrowser()->showMonth());
        $this->assertTrue($defaults->getDataBrowser()->showLabels());
        $this->assertFalse($defaults->getDataBrowser()->showCreateLink());
        $this->assertFalse($defaults->getDataBrowser()->showActiveDaysOnly());
        $this->assertFalse($defaults->getDataBrowser()->reverseMode());
        $this->assertTrue($defaults->getGeneral()->getWeekStart()->isMonday());

        $this->assertTrue($account->getDataBrowser()->showMonth());
        $this->assertFalse($account->getDataBrowser()->showLabels());
        $this->assertTrue($account->getDataBrowser()->showCreateLink());
        $this->assertTrue($account->getDataBrowser()->showActiveDaysOnly());
        $this->assertTrue($account->getDataBrowser()->reverseMode());
        $this->assertTrue($account->getGeneral()->getWeekStart()->isSunday());

        $account->set('data-browser.DB_DISPLAY_MODE', 'unknown');
        $account->set('general.WEEK_START', 'unknown');

        $this->assertFalse($account->getDataBrowser()->showMonth());
        $this->assertTrue($account->getGeneral()->getWeekStart()->isMonday());
    }

    public function testThatAllCategoriesAreAccessible(): void
    {
        $config = new RunalyzeConfigurationList(new FakeTranslator());

        $this->assertIsObject($config->getActivityForm());
        $this->assertIsObject($config->getActivityView());
        $this->assertIsObject($config->getBasicEndurance());
        $this->assertIsObject($config->getData());
        $this->assertIsObject($config->getDataBrowser());
        $this->assertIsObject($config->getDesign());
        $this->assertIsObject($config->getGeneral());
        $this->assertIsObject($config->getPrivacy());
        $this->assertIsObject($config->getTrimp());
        $this->assertIsFloat($config->getVO2maxCorrectionFactor());
    }

    public function testThatUnitSystemIsPersistent(): void
    {
        $config = new RunalyzeConfigurationList(new FakeTranslator());

        $this->assertSame($config->getUnitSystem(), $config->getUnitSystem());
    }

    public function testSetPropagatesUpdateIntoAlreadyCachedCategoryObject(): void
    {
        $config = new RunalyzeConfigurationList(new FakeTranslator());

        $privacy = $config->getPrivacy();
        $this->assertFalse($privacy->isListPublic(), 'default value must be false before the update');

        $config->set('privacy.TRAINING_LIST_PUBLIC', 'true');

        $this->assertTrue($privacy->isListPublic(), 'the previously-cached Privacy instance must reflect the update in place');
        $this->assertSame($privacy, $config->getPrivacy(), 'getPrivacy() must still return the very same cached instance');
    }

    public function testSetDoesNotAffectDifferentCachedCategory(): void
    {
        $config = new RunalyzeConfigurationList(new FakeTranslator());

        $privacy = $config->getPrivacy();
        $this->assertFalse($privacy->isListPublic());

        $config->set('not-a-real-category.SOME_KEY', 'irrelevant');

        $this->assertFalse($privacy->isListPublic(), 'an update to an unrelated/uncached category prefix must not leak into Privacy');
    }
}
