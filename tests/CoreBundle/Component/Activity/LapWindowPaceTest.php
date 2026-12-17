<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Runalyze\Activity\Duration;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindow;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindowOptions;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindowTable;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Configuration;
use Runalyze\Data\Laps\Laps;
use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Metrics\Velocity\Unit\SecondsPerKilometer;
use Runalyze\Model\Activity\Entity as Activity;
use Runalyze\Model\Activity\Splits\Entity as Splits;
use Runalyze\Model\Sport\Entity as Sport;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Parameter\Application\HeartRateUnit;
use Runalyze\Parser\Activity\FileType\FitWorkoutStep;
use Runalyze\Profile\Sport\SportProfile;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Runalyze\Translation\TranslatorRegistry;

#[Group('default')]
final class LapWindowPaceTest extends TestCase
{
    #[DataProvider('sportUnits')]
    public function testDisplaysPaceGoalLapAndFitTargetInSportUnit(
        int $unit,
        string $lap,
        string $difference,
        string $target,
        string $average
    ): void {
        $targetKey = FitWorkoutStep::ADD_TARGET_SPEED . ' low';
        $heartRateKey = FitWorkoutStep::ADD_TARGET_HR . ' low';
        $unsafeKey = '<img src=x>';
        $unsafeValue = '<img src=y>';
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.HEART_RATE_UNIT' => 'bpm',
        ]);
        $activity = new Activity([
            Activity::DISTANCE => 2.0,
            Activity::TIME_IN_SECONDS => 590,
            Activity::SPLITS => '',
            Activity::SPLITS_ADDITIONAL => json_encode([
                'keys' => [$targetKey, $heartRateKey, $unsafeKey],
                'data' => [
                    [
                        $targetKey => 3,
                        $heartRateKey => 130,
                        $unsafeKey => $unsafeValue,
                    ],
                    [
                        $targetKey => 4,
                        $heartRateKey => 140,
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
        ], $translator);
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn($activity);
        $context->method('viewSettings')->willReturn(new AccountActivityViewSettings($configuration));
        $context->method('sport')->willReturn(new Sport([
            Sport::PACE_UNIT => $unit,
        ]));
        $context->method('trackdata')->willReturn(new Trackdata([
            Trackdata::TIME => [0, 280, 590],
            Trackdata::DISTANCE => [0, 1, 2],
            Trackdata::POWER => [230, 230, 230],
        ], $translator));
        $context->method('titleWithComment')->willReturn('Lap pace test');

        ob_start();
        try {
            $window = new LapWindow($context, new LapWindowOptions(distance: '1', demandedPace: '5:00'), '/activity/42/splits-info', $translator);
            $window->display();
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $this->assertStringContainsString('id="rounds-info-window" data-runalyze-tablesorter', $html);
        $this->assertStringNotContainsString('data-runalyze-tablesorter-selector', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('<td>' . $lap . '</td>', $html);
        $this->assertStringContainsString('<td><span class="plus">+' . $difference . '</span></td>', $html);
        $this->assertStringContainsString('<td>' . $target . '</td>', $html);
        $this->assertStringContainsString('<td class="c">' . $average . '</td>', $html);
        $data = $window->templateData();
        $this->assertSame('1', $data['distance']);
        $this->assertStringContainsString('<td>230&nbsp;W</td>', (string) $data['table_html']);
        $this->assertStringContainsString('<td>130&nbsp;bpm</td>', (string) $data['table_html']);
        $this->assertStringContainsString('<td>140&nbsp;bpm</td>', (string) $data['table_html']);
        $this->assertStringContainsString('&lt;img src=x&gt;', (string) $data['table_html']);
        $this->assertStringContainsString('&lt;img src=y&gt;', (string) $data['table_html']);
        $this->assertStringNotContainsString('<img', (string) $data['table_html']);
        $this->assertSame($data['table_html'], $window->templateData()['table_html']);
    }

    public function testMismatchedHandmadeLapsKeepRecordedValuesWithoutLegacyState(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = new FakeTranslator();
            $settings = new AccountActivityViewSettings(new RunalyzeConfigurationList($translator, [
                'general.HEART_RATE_UNIT' => HeartRateUnit::BPM,
            ]));
            $context = $this->createStub(ActivityPresentationContext::class);
            $context->method('activity')->willReturn(new Activity([
                Activity::DISTANCE => 2.0,
                Activity::TIME_IN_SECONDS => 590,
                Activity::SPLITS => 'R1.000|5:00',
            ], $translator));
            $context->method('viewSettings')->willReturn($settings);
            $context->method('sport')->willReturn(new Sport([
                Sport::PACE_UNIT => PaceEnum::SECONDS_PER_KILOMETER,
            ]));
            $context->method('trackdata')->willReturn(new Trackdata([
                Trackdata::TIME => [0, 280, 590],
                Trackdata::DISTANCE => [0, 1, 2],
            ], $translator));
            $context->method('titleWithComment')->willReturn('Recorded laps');

            $window = new LapWindow($context, new LapWindowOptions(), '/activity/42/splits-info', $translator);
            $data = $window->templateData();

            $this->assertTrue($data['has_handmade_splits']);
            $this->assertTrue($data['handmade_laps_differ']);
            $this->assertSame('', $data['distance']);
            $this->assertStringContainsString('<td>5:00/km</td>', (string) $data['table_html']);
            $this->assertStringNotContainsString('<td>4:40/km</td>', (string) $data['table_html']);
            $this->assertFalse(TranslatorRegistry::has());
            $this->assertSame([], new ReflectionProperty(Configuration::class, 'Categories')->getValue());
        });
    }

    public function testTargetHeartRateWithoutRecordedHeartRateUsesNoLegacyConfiguration(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $translator = new FakeTranslator();
            $settings = new AccountActivityViewSettings(new RunalyzeConfigurationList($translator, [
                'general.HEART_RATE_UNIT' => HeartRateUnit::HRRESERVE,
                'data.HF_MAX' => '200',
                'data.HF_REST' => '50',
            ]));
            $laps = new Laps($translator, $settings);
            $laps->readFrom(new Splits('R1.000|5:00'));
            $targetKey = FitWorkoutStep::ADD_TARGET_HR . ' low';

            $table = new LapWindowTable(
                $laps,
                new Duration(),
                0.0,
                new SecondsPerKilometer(),
                SportProfile::RUNNING,
                $translator,
                [
                    'keys' => [$targetKey],
                    'data' => [[
                        $targetKey => 150,
                    ]],
                ]
            );
            $table->setAverage(300);

            $this->assertFalse($laps->at(0)->hasHR());
            $this->assertStringContainsString('<td>150&nbsp;bpm</td>', $table->html());
            $this->assertFalse(TranslatorRegistry::has());
            $this->assertSame([], new ReflectionProperty(Configuration::class, 'Categories')->getValue());
        });
    }

    /**
     * @return iterable<string, array{int, string, string, string, string}>
     */
    public static function sportUnits(): iterable
    {
        yield 'pace' => [PaceEnum::SECONDS_PER_KILOMETER, '4:40/km', '0:20/km', '5:33/km', '4:55/km'];
        yield 'speed' => [PaceEnum::KILOMETER_PER_HOUR, '12,9&nbsp;km/h', '0,9&nbsp;km/h', '10,8&nbsp;km/h', '12,2&nbsp;km/h'];
    }
}
