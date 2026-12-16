<?php

declare(strict_types=1);

namespace Runalyze\View\Window\Laps;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\LapWindowOptions;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Model\Activity\Entity as Activity;
use Runalyze\Model\Sport\Entity as Sport;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Parser\Activity\FileType\FitWorkoutStep;
use Runalyze\Tests\Fake\FakeTranslator;

final class WindowPaceTest extends TestCase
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
        ]);
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn($activity);
        $context->method('configuration')->willReturn($configuration);
        $context->method('viewSettings')->willReturn(new AccountActivityViewSettings($configuration));
        $context->method('sport')->willReturn(new Sport([
            Sport::PACE_UNIT => $unit,
        ]));
        $context->method('trackdata')->willReturn(new Trackdata([
            Trackdata::TIME => [0, 280, 590],
            Trackdata::DISTANCE => [0, 1, 2],
            Trackdata::POWER => [230, 230, 230],
        ]));
        $context->method('titleWithComment')->willReturn('Lap pace test');

        ob_start();
        try {
            $window = new Window($context, new LapWindowOptions(distance: '1', demandedPace: '5:00'), '/activity/42/splits-info', $translator);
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

    /**
     * @return iterable<string, array{int, string, string, string, string}>
     */
    public static function sportUnits(): iterable
    {
        yield 'pace' => [PaceEnum::SECONDS_PER_KILOMETER, '4:40/km', '0:20/km', '5:33/km', '4:55/km'];
        yield 'speed' => [PaceEnum::KILOMETER_PER_HOUR, '12,9&nbsp;km/h', '0,9&nbsp;km/h', '10,8&nbsp;km/h', '12,2&nbsp;km/h'];
    }
}
