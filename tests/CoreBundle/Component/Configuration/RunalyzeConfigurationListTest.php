<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration;

use ArrayObject;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Configuration\GeneralSettingsForm;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Configuration\Handle;
use Runalyze\Parameter\Application\ActivityPlotMode;
use Runalyze\Parameter\Application\ActivityRoutePrivacy;
use Runalyze\Parameter\Application\PaceAxisType;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\TranslatorRegistry;
use RuntimeException;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class RunalyzeConfigurationListTest extends \PHPUnit\Framework\TestCase
{
    public function testConstructorLoadsDefaultConfiguration(): void
    {
        $config = new RunalyzeConfigurationList(new FakeTranslator());

        $this->assertSame('metric', $config->get('general.DISTANCE_UNIT_SYSTEM'));
        $this->assertSame('kg', $config->get('general.WEIGHT_UNIT'));
    }

    public function testCategoryDefaultsAreIndependentOfStoredConfiguration(): void
    {
        $config = new RunalyzeConfigurationList(new FakeTranslator(), [
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            'custom.CUSTOM_KEY' => 'custom',
        ]);

        $defaults = $config->getDefaultVariablesByCategory();

        $this->assertCount(10, $defaults);
        $this->assertSame('metric', $defaults['general']['DISTANCE_UNIT_SYSTEM']);
        $this->assertSame('200', $defaults['data']['HF_MAX']);
        $this->assertSame('1', $defaults['general']['RUNNINGSPORT']);
        $this->assertArrayNotHasKey('custom', $defaults);
        $this->assertSame('imperial', $config->get('general.DISTANCE_UNIT_SYSTEM'));
    }

    public function testTableReferencesAreDerivedFromConfigurationCategories(): void
    {
        $config = new RunalyzeConfigurationList(new FakeTranslator());

        $this->assertSame([
            'MAINSPORT' => 'sport',
            'RUNNINGSPORT' => 'sport',
        ], $config->getTableReferences());
    }

    public function testActivityPresentationSettingsAreIsolatedBetweenAccounts(): void
    {
        $translator = new FakeTranslator();
        $owner = new AccountActivityViewSettings(new RunalyzeConfigurationList($translator, [
            'activity-view.TRAINING_PLOT_MODE' => ActivityPlotMode::PACE_HR_ELEVATION,
            'activity-view.TRAINING_MAP_SHOW_FIRST' => 'true',
            'activity-view.TRAINING_PLOT_SMOOTH' => 'true',
            'activity-view.PACE_Y_LIMIT_MIN' => '180',
            'activity-view.PACE_Y_LIMIT_MAX' => '480',
            'activity-view.PACE_Y_AXIS_TYPE' => PaceAxisType::REVERSE,
            'activity-view.PACE_HIDE_OUTLIERS' => 'true',
            'activity-view.TRAINING_PLOT_SPLITS_ZERO' => 'false',
            'activity-view.SHOW_SECTIONS_FULLHEIGHT' => 'true',
            'activity-view.ELEVATION_TRESHOLD' => '7',
            'activity-form.TRAINING_DO_ELEVATION' => 'false',
            'vo2max.VO2MAX_USE_CORRECTION_FOR_ELEVATION' => 'true',
            'vo2max.VO2MAX_CORRECTION_POSITIVE_ELEVATION' => '5',
            'vo2max.VO2MAX_CORRECTION_NEGATIVE_ELEVATION' => '-3',
        ]));
        $viewer = new AccountActivityViewSettings(new RunalyzeConfigurationList($translator));

        $this->assertTrue($owner->plotSettings()->showMapFirst());
        $this->assertTrue($owner->plotSettings()->getPlotMode()->showCollection());
        $this->assertTrue($owner->plotSettings()->shouldSmoothCurves());
        $this->assertSame('180', $owner->plotSettings()->getPaceAxisMinimum()->valueAsString());
        $this->assertSame('480', $owner->plotSettings()->getPaceAxisMaximum()->valueAsString());
        $this->assertSame(PaceAxisType::REVERSE, $owner->plotSettings()->getPaceAxisType()->valueAsString());
        $this->assertTrue($owner->plotSettings()->ignorePaceOutliers());
        $this->assertFalse($owner->plotSettings()->startSplitsAtZero());
        $this->assertTrue($owner->plotSettings()->showSectionsFullheight());
        $this->assertFalse($owner->isAutomaticElevationCorrectionActivated());
        $this->assertSame(7, $owner->elevationCalculationThreshold());
        $this->assertTrue($owner->elevationCalculationMethod()->usesThreshold());
        $this->assertTrue($owner->useElevationCorrection());
        $this->assertSame(5, $owner->additionalDistancePerPositiveElevation());
        $this->assertSame(-3, $owner->additionalDistancePerNegativeElevation());

        $this->assertFalse($viewer->plotSettings()->showMapFirst());
        $this->assertTrue($viewer->plotSettings()->getPlotMode()->showSeperated());
        $this->assertFalse($viewer->plotSettings()->shouldSmoothCurves());
        $this->assertTrue($viewer->plotSettings()->startSplitsAtZero());
        $this->assertTrue($viewer->isAutomaticElevationCorrectionActivated());
        $this->assertSame(3, $viewer->elevationCalculationThreshold());
        $this->assertFalse($viewer->useElevationCorrection());
        $this->assertSame(2, $viewer->additionalDistancePerPositiveElevation());
        $this->assertSame(-1, $viewer->additionalDistancePerNegativeElevation());
    }

    public function testStoredMarathonShapeUpdatesAreAccountLocal(): void
    {
        $translator = new FakeTranslator();
        $first = new RunalyzeConfigurationList($translator);
        $second = new RunalyzeConfigurationList($translator, [
            'data.BASIC_ENDURANCE' => '42',
        ]);

        $this->assertSame(0, $first->getData()->getMarathonShape());

        $first->set('data.BASIC_ENDURANCE', '75');

        $this->assertSame(75, $first->getData()->getMarathonShape());
        $this->assertSame(42, $second->getData()->getMarathonShape());
    }

    public function testStoredPerformanceValuesAndMinimumTrimpMaxima(): void
    {
        $config = new RunalyzeConfigurationList(new FakeTranslator(), [
            'data.VO2MAX_FORM' => '42.75',
            'data.VO2MAX_CORRECTOR' => '0.81234',
            'data.BASIC_ENDURANCE' => '68',
            'data.MAX_ATL' => '12',
            'data.MAX_CTL' => '0',
            'data.MAX_TRIMP' => '90',
        ]);
        $data = $config->getData();

        $this->assertEqualsWithDelta(42.75, $data->getVO2maxShape(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(0.81234, $data->getVO2maxCorrectionFactor(), PHP_FLOAT_EPSILON);
        $this->assertSame(68, $data->getMarathonShape());
        $this->assertSame(12, $data->getMaximalAtl());
        $this->assertSame(1, $data->getMaximalCtl());
        $this->assertSame(90, $data->getMaximalTrimp());

        $config->set('data.MAX_ATL', '0');
        $config->set('data.MAX_TRIMP', '0');

        $this->assertSame(1, $data->getMaximalAtl());
        $this->assertSame(1, $data->getMaximalTrimp());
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

    public function testGeneralSettingsFormsAreIndependentWithoutRegisteredTranslator(): void
    {
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
            $translator = new FakeTranslator();
            $first = new RunalyzeConfigurationList($translator, [
                'general.DISTANCE_UNIT_SYSTEM' => 'metric',
            ]);
            $second = new RunalyzeConfigurationList($translator, [
                'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            ]);
            /** @var ArrayObject<int, array{string, string, string}> $writes */
            $writes = new ArrayObject();
            $persist = static function (string $category, string $key, string $value) use ($writes): void {
                $writes[] = [$category, $key, $value];
            };
            $firstForm = GeneralSettingsForm::fromConfiguration($first, [], $persist);
            $secondForm = GeneralSettingsForm::fromConfiguration($second, [], $persist);
            $reload = static fn (Handle $handle): int => $handle->reloadFlag();

            foreach ([$firstForm, $secondForm] as $form) {
                $fieldsets = $form->createFieldsets();
                $this->assertCount(8, $fieldsets);
                foreach ($fieldsets as $index => $fieldset) {
                    $data = $fieldset->templateData();
                    $this->assertSame('_legend_' . $index, $data['id']);
                    $this->assertSame($index !== 0, $data['collapsed']);
                    $this->assertNotEmpty($data['fields']);
                }
            }
            $this->assertSame(ReloadFlag::NONE, $secondForm->applyValidatedSettings([
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
            ], $reload));
            $this->assertSame(ReloadFlag::ALL, $firstForm->applyValidatedSettings([
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
            ], $reload));
            $this->assertSame(ReloadFlag::NONE, $firstForm->applyValidatedSettings([
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
            ], $reload));
            $this->assertSame([['general', 'DISTANCE_UNIT_SYSTEM', 'imperial']], $writes->getArrayCopy());
            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $property->setValue(null, $originalTranslator);
        }
    }

    public function testGeneralSettingsRunCallbacksOnlyAfterAllCategoriesHaveBeenPersisted(): void
    {
        $configuration = new RunalyzeConfigurationList(new FakeTranslator());
        /** @var ArrayObject<int, array{string, string, string}> $writes */
        $writes = new ArrayObject();
        /** @var ArrayObject<int, string> $processed */
        $processed = new ArrayObject();
        $expectedWrites = [
            ['general', 'DISTANCE_UNIT_SYSTEM', 'imperial'],
            ['activity-form', 'PLZ', 'Berlin, de'],
        ];
        $form = GeneralSettingsForm::fromConfiguration($configuration, [], function (string $category, string $key, string $value) use ($writes, $processed): void {
            $this->assertSame([], $processed->getArrayCopy());
            $writes[] = [$category, $key, $value];
        });
        $processChange = function (Handle $handle) use ($writes, $processed, $expectedWrites): int {
            $this->assertSame($expectedWrites, $writes->getArrayCopy());
            $processed[] = $handle->key();

            return $handle->reloadFlag();
        };

        $settings = [
            'PLZ' => 'Berlin, de',
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
        ];
        $this->assertSame(ReloadFlag::ALL, $form->applyValidatedSettings($settings, $processChange));
        $this->assertSame($expectedWrites, $writes->getArrayCopy());
        $this->assertSame(['DISTANCE_UNIT_SYSTEM', 'PLZ'], $processed->getArrayCopy());

        $this->assertSame(ReloadFlag::NONE, $form->applyValidatedSettings($settings, $processChange));
        $this->assertSame($expectedWrites, $writes->getArrayCopy());
        $this->assertSame(['DISTANCE_UNIT_SYSTEM', 'PLZ'], $processed->getArrayCopy());
    }

    public function testGeneralSettingsDoNotRunDeferredCallbacksWhenPersistenceFails(): void
    {
        $configuration = new RunalyzeConfigurationList(new FakeTranslator());
        /** @var ArrayObject<int, array{string, string, string}> $writes */
        $writes = new ArrayObject();
        /** @var ArrayObject<int, string> $processed */
        $processed = new ArrayObject();
        $form = GeneralSettingsForm::fromConfiguration($configuration, [], static function (string $category, string $key, string $value) use ($writes): void {
            if ($category === 'activity-form') {
                throw new RuntimeException('Persistence failed');
            }

            $writes[] = [$category, $key, $value];
        });
        $processChange = static function (Handle $handle) use ($processed): int {
            $processed[] = $handle->key();

            return $handle->reloadFlag();
        };

        try {
            $form->applyValidatedSettings([
                'DISTANCE_UNIT_SYSTEM' => 'imperial',
                'PLZ' => 'Berlin, de',
            ], $processChange);
            $this->fail('The exception must propagate.');
        } catch (RuntimeException $runtimeException) {
            $this->assertSame('Persistence failed', $runtimeException->getMessage());
        }

        $this->assertSame([['general', 'DISTANCE_UNIT_SYSTEM', 'imperial']], $writes->getArrayCopy());
        $this->assertSame([], $processed->getArrayCopy());
    }

    public function testPerformanceSettingsUseExplicitChangeProcessorWithoutLegacyRecalculation(): void
    {
        $configuration = new RunalyzeConfigurationList(new FakeTranslator(), [
            'trimp.ATL_DAYS' => '7',
            'trimp.CTL_DAYS' => '42',
        ]);
        /** @var ArrayObject<int, array{string, string, string}> $writes */
        $writes = new ArrayObject();
        /** @var ArrayObject<int, string> $processed */
        $processed = new ArrayObject();
        $form = GeneralSettingsForm::fromConfiguration($configuration, [], static function (string $category, string $key, string $value) use ($writes): void {
            $writes[] = [$category, $key, $value];
        });
        $processChange = static function (Handle $handle) use ($processed): int {
            $processed[] = $handle->key();

            return $handle->reloadFlag();
        };

        $this->assertSame(ReloadFlag::PLUGINS, $form->applyValidatedSettings([
            'ATL_DAYS' => 10,
            'CTL_DAYS' => 50,
        ], $processChange));
        $this->assertSame([
            ['trimp', 'ATL_DAYS', '10'],
            ['trimp', 'CTL_DAYS', '50'],
        ], $writes->getArrayCopy());
        $this->assertSame(['ATL_DAYS', 'CTL_DAYS'], $processed->getArrayCopy());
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

    public function testChartAndMapPreferencesUseValidatedAccountValues(): void
    {
        $translator = new FakeTranslator();
        $owner = new RunalyzeConfigurationList($translator, [
            'activity-view.TRAINING_PLOT_SMOOTH' => 'true',
            'activity-view.TRAINING_MAP_ZOOM_ON_SCROLL' => 'true',
            'activity-view.TRAINING_LEAFLET_LAYER' => 'OpenTopoMap',
            'activity-view.PACE_Y_LIMIT_MIN' => '180',
            'activity-view.PACE_Y_LIMIT_MAX' => '600',
            'activity-view.PACE_Y_AXIS_TYPE' => PaceAxisType::REVERSE,
            'activity-view.PACE_HIDE_OUTLIERS' => 'true',
        ]);
        $viewer = new RunalyzeConfigurationList($translator);
        $settings = $owner->getActivityView();
        $defaults = $viewer->getActivityView();

        $this->assertTrue($settings->shouldSmoothCurves());
        $this->assertTrue($settings->isMapZoomOnScrollEnabled());
        $this->assertSame('OpenTopoMap', $settings->getMapLayer());
        $this->assertSame(180, (int) $settings->getPaceAxisMinimum()->value());
        $this->assertSame(600, (int) $settings->getPaceAxisMaximum()->value());
        $this->assertSame(PaceAxisType::REVERSE, $settings->getPaceAxisType()->valueAsString());
        $this->assertTrue($settings->ignorePaceOutliers());
        $this->assertFalse($defaults->shouldSmoothCurves());
        $this->assertFalse($defaults->isMapZoomOnScrollEnabled());
        $this->assertSame('OpenStreetMap', $defaults->getMapLayer());
        $this->assertTrue($defaults->getPaceAxisMinimum()->automatic());
        $this->assertTrue($defaults->getPaceAxisMaximum()->automatic());
        $this->assertSame(PaceAxisType::AS_SPEED, $defaults->getPaceAxisType()->valueAsString());
        $this->assertFalse($defaults->ignorePaceOutliers());

        $owner->set('activity-view.PACE_Y_LIMIT_MIN', 'invalid');
        $owner->set('activity-view.PACE_Y_LIMIT_MAX', 'invalid');
        $owner->set('activity-view.PACE_Y_AXIS_TYPE', 'invalid');

        $this->assertTrue($settings->getPaceAxisMinimum()->automatic());
        $this->assertTrue($settings->getPaceAxisMaximum()->automatic());
        $this->assertSame(PaceAxisType::AS_SPEED, $settings->getPaceAxisType()->valueAsString());
    }

    public function testSamplingAndRouteSettingsUseValidatedAccountValues(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'activity-view.TRAINING_PLOT_PRECISION' => '50m',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'true',
            'activity-view.GMAP_PATH_PRECISION' => '1',
            'activity-view.GMAP_PATH_BREAK' => 'no',
        ]);
        $settings = $configuration->getActivityView();
        $defaults = new RunalyzeConfigurationList($translator)->getActivityView();

        $this->assertTrue($settings->getPlotPrecision()->byDistance());
        $this->assertSame(50, $settings->getPlotPrecision()->distanceStep());
        $this->assertTrue($settings->usesTimeAsXAxis());
        $this->assertSame('1', $settings->getRoutePrecision()->valueAsString());
        $this->assertTrue($settings->getRouteBreak()->never());
        $this->assertSame(200, $defaults->getPlotPrecision()->numberOfPoints());
        $this->assertFalse($defaults->usesTimeAsXAxis());
        $this->assertSame('5', $defaults->getRoutePrecision()->valueAsString());
        $this->assertSame('15', $defaults->getRouteBreak()->valueAsString());

        $configuration->set('activity-view.TRAINING_PLOT_PRECISION', 'invalid');
        $configuration->set('activity-view.GMAP_PATH_PRECISION', 'invalid');
        $configuration->set('activity-view.GMAP_PATH_BREAK', 'invalid');

        $this->assertSame(200, $settings->getPlotPrecision()->numberOfPoints());
        $this->assertSame('5', $settings->getRoutePrecision()->valueAsString());
        $this->assertSame('15', $settings->getRouteBreak()->valueAsString());
    }

    public function testLegacyCalendarAndDesignCallbacksUseTheirOwnCategoryValues(): void
    {
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
            $configuration = new RunalyzeConfigurationList(new FakeTranslator());
            $browser = $configuration->getDataBrowser()->getLegacyCategory();
            $design = $configuration->getDesign()->getLegacyCategory();

            $this->expectOutputString(
                '<template data-runalyze-command="change-data-browser-range" data-runalyze-range="month"></template>'
                . '<template data-runalyze-command="set-background-image" data-runalyze-background="assets/v2.x/img/backgrounds/test&amp;name.jpg"></template>'
                . '<template data-runalyze-command="change-data-browser-range" data-runalyze-range="week"></template>'
            );

            $this->assertSame(ReloadFlag::NONE, $browser->updateFromValidatedValues([
                'DB_DISPLAY_MODE' => 'month',
            ]));
            $this->assertSame(ReloadFlag::NONE, $design->updateFromValidatedValues([
                'DESIGN_BG_FILE' => 'folder/test&name.jpg',
            ]));
            $this->assertSame(ReloadFlag::NONE, $browser->updateFromValidatedValues([
                'DB_DISPLAY_MODE' => 'week',
            ]));
            $this->assertSame(ReloadFlag::NONE, $browser->updateFromValidatedValues([
                'DB_DISPLAY_MODE' => 'week',
            ]));
            $this->assertSame('assets/v2.x/img/backgrounds/test&name.jpg', $design->backgroundImage());
            $this->assertSame('assets/v2.x/img/backgrounds/runalyze.jpg', $configuration->getDesign()->getBackgroundImage());
            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $property->setValue(null, $originalTranslator);
        }
    }

    public function testDesignPathUsesOnlyTheConfiguredFilename(): void
    {
        $configuration = new RunalyzeConfigurationList(new FakeTranslator(), [
            'design.DESIGN_BG_FILE' => 'public/assets/v2.x/img/backgrounds/example.jpg',
        ]);

        $this->assertSame('assets/v2.x/img/backgrounds/example.jpg', $configuration->getDesign()->getBackgroundImage());
        $this->assertSame($configuration->getDesign()->getBackgroundImage(), $configuration->getDesign()->getLegacyCategory()->backgroundImage());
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

    public function testCurrentVO2maxShapeUsesOnlyPositiveManualValuesAndNormalizesDecimals(): void
    {
        $config = new RunalyzeConfigurationList(new FakeTranslator(), [
            'data.VO2MAX_FORM' => '42.3',
        ]);

        $this->assertEqualsWithDelta(42.3, $config->getCurrentVO2maxShape(), PHP_FLOAT_EPSILON);

        foreach (['45.5', '45,5', 45.5] as $manualValue) {
            $config->set('vo2max.VO2MAX_MANUAL_VALUE', $manualValue);
            $this->assertEqualsWithDelta(45.5, $config->getCurrentVO2maxShape(), PHP_FLOAT_EPSILON);
        }

        foreach (['0', '-1', '', null] as $manualValue) {
            $config->set('vo2max.VO2MAX_MANUAL_VALUE', $manualValue);
            $this->assertEqualsWithDelta(42.3, $config->getCurrentVO2maxShape(), PHP_FLOAT_EPSILON);
        }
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
