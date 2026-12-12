<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityDataview;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinker;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetMetadataProvider;
use Runalyze\Model\Sport\Entity as SportEntity;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class ActivityDataviewTest extends TestCase
{
    public function testDatasetFormattingUsesTheOwnersSettingsAcrossAccounts(): void
    {
        $activity = [
            'id' => 42,
            'sportid' => 7,
            'time' => gmmktime(12, 0, 0, 1, 4, 2024),
            's' => 1800,
            'distance' => 5.0,
            'pulse_avg' => 160,
            'cadence' => 85,
            'kcal' => 100,
            'temperature' => 20.0,
            'humidity' => 50.0,
            'wind_speed' => 10.0,
            'vo2max' => 40.0,
            'vo2max_with_elevation' => 50.0,
            'use_vo2max' => 1,
        ];
        $owner = $this->context($activity, [
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            'general.ENERGY_UNIT' => 'kJ',
            'general.TEMPERATURE_UNIT' => '°F',
            'general.HEART_RATE_UNIT' => 'hfres',
            'general.RUNNINGSPORT' => '7',
            'general.WEEK_START' => '0',
            'activity-view.TRAINING_DECIMALS' => '2',
            'data.HF_MAX' => '200',
            'data.HF_REST' => '40',
            'data.VO2MAX_CORRECTOR' => '1.2',
            'data.VO2MAX_FORM' => '60',
            'vo2max.VO2MAX_USE_CORRECTION_FOR_ELEVATION' => 'true',
        ]);
        $viewer = $this->context($activity, [
            'general.DISTANCE_UNIT_SYSTEM' => 'metric',
            'general.ENERGY_UNIT' => 'kcal',
            'general.TEMPERATURE_UNIT' => '°C',
            'general.HEART_RATE_UNIT' => 'bpm',
            'general.RUNNINGSPORT' => '8',
            'general.WEEK_START' => '1',
            'activity-view.TRAINING_DECIMALS' => '1',
            'data.HF_MAX' => '180',
            'data.HF_REST' => '60',
            'data.VO2MAX_CORRECTOR' => '1.0',
            'data.VO2MAX_FORM' => '50',
            'vo2max.VO2MAX_USE_CORRECTION_FOR_ELEVATION' => 'false',
        ]);

        $ownerView = $owner->dataview();
        $viewerView = $viewer->dataview();
        $this->assertSame(ActivityDataview::class, $ownerView::class);
        $this->assertSame(ActivityLinker::class, $owner->linker()::class);
        $this->assertSame('3.11&nbsp;mi', $ownerView->distance());
        $this->assertStringEndsWith('&nbsp;km', $viewerView->distance());
        $this->assertSame('75&nbsp;%', $ownerView->hrAvg()->string());
        $this->assertSame('160&nbsp;bpm', $viewerView->hrAvg()->string());
        $this->assertSame(200, $ownerView->hrAvg()->getHRmax());
        $this->assertSame(180, $viewerView->hrAvg()->getHRmax());
        $this->assertSame('170&nbsp;spm', $ownerView->cadence()->asString());
        $this->assertSame('85&nbsp;rpm', $viewerView->cadence()->asString());
        $this->assertSame('kJ', $ownerView->energy()->unit());
        $this->assertSame('kcal', $viewerView->energy()->unit());
        $this->assertEqualsWithDelta(68.0, $ownerView->temperature()->valueInPreferredUnit(), 0.0001);
        $this->assertEqualsWithDelta(20.0, $viewerView->temperature()->valueInPreferredUnit(), 0.0001);
        $this->assertSame('°F', $ownerView->heatIndex()->unit());
        $this->assertSame('°C', $viewerView->heatIndex()->unit());
        $this->assertSame('°F', $ownerView->windChillFactor()->unit());
        $this->assertSame('°C', $viewerView->windChillFactor()->unit());
        $this->assertEqualsWithDelta(50.0, $ownerView->usedVO2maxValue(), 0.0001);
        $this->assertEqualsWithDelta(40.0, $viewerView->usedVO2maxValue(), 0.0001);
        $this->assertEqualsWithDelta(60.0, $ownerView->vo2max()->exactValue(), 0.0001);
        $this->assertEqualsWithDelta(40.0, $viewerView->vo2max()->exactValue(), 0.0001);
        $this->assertStringContainsString('fa-arrow-right', $ownerView->effectiveVO2maxIcon());
        $this->assertStringContainsString('fa-arrow-down', $viewerView->effectiveVO2maxIcon());
        $this->assertStringContainsString('start=' . gmmktime(0, 0, 0, 12, 31, 2023), $owner->linker()->weekLink('Week'));
        $this->assertStringContainsString('start=' . gmmktime(0, 0, 0, 1, 1, 2024), $viewer->linker()->weekLink('Week'));
        $this->assertSame('3.11&nbsp;mi', $ownerView->distance());
        $this->assertSame('75&nbsp;%', $ownerView->hrAvg()->string());
        $this->assertSame(360, $ownerView->paceInSecondsPerKilometer());
        $this->assertSame($ownerView->duration(), $ownerView->duration());
    }

    public function testMissingValuesDoNotRequireLegacyConfiguration(): void
    {
        $view = $this->context([
            'id' => 42,
            'sportid' => 7,
        ], [
            'general.TEMPERATURE_UNIT' => '°F',
            'general.RUNNINGSPORT' => '7',
        ])->dataview();

        $this->assertSame('', $view->distanceWithoutEmptyDecimals());
        $this->assertSame(0, $view->cadence()->value());
        $this->assertSame(0, $view->strideLength()->centimeter());
        $this->assertNull($view->hrAvg()->inBPM());
        $this->assertNull($view->temperature()->value());
        $this->assertTrue($view->heatIndex()->isUnknown());
        $this->assertSame('°F', $view->heatIndex()->unit());
        $this->assertSame('', $view->effectiveVO2maxIcon());
    }

    public function testWindChillRejectsUnknownWeather(): void
    {
        $view = $this->context([
            'id' => 42,
        ], [])->dataview();

        $this->expectException(InvalidArgumentException::class);
        $view->windChillFactor();
    }

    /**
     * @param array<string, mixed> $activity
     * @param array<string, mixed> $variables
     */
    private function context(array $activity, array $variables): DatasetContext
    {
        $translator = new FakeTranslator();
        $metadata = $this->createStub(DatasetMetadataProvider::class);
        $metadata->method('sport')->willReturn(new SportEntity([
            'id' => 7,
            'name' => 'Running',
            'img' => 'fa-running',
        ]));

        return new DatasetContext($activity, $translator, $metadata, configuration: new RunalyzeConfigurationList($translator, $variables));
    }
}
