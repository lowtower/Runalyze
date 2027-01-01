<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Section;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\PaceFormatter;
use App\Component\Activity\Tool\AerobicDecoupling;
use App\Component\Activity\TrainingView\Box\BoxedValue;
use App\Component\Chart\Activity\ActivityChart;
use App\Component\Chart\ChartColor;
use App\Component\Chart\ChartDefinition;
use App\Component\Configuration\Parameter\DistanceUnitSystem;
use Symfony\Contracts\Translation\TranslatorInterface;

class SectionDecouplingRow extends TrainingViewSectionRow
{
    private const int SECONDS_PER_MINUTE = 60;

    /**
     * Less is a sign of good aerobic endurance according to TrainingPeaks [%]
     */
    private const int GOOD_BELOW = 5;

    public function __construct(
        ActivityPresentationContext $Context,
        private readonly AerobicDecoupling $decoupling,
        private readonly bool $isPower,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct($Context);
    }

    protected function setContent(): void
    {
        $this->BoxedValues[] = new BoxedValue(
            number_format($this->decoupling->percentage(), 1, ',', ''),
            '%',
            $this->translator->trans('good below %value%', [
                '%value%' => self::GOOD_BELOW . "\u{A0}%",
            ])
        );

        $pace = new PaceFormatter($this->Context->sport()->paceUnit);
        $output = fn (float $value): string => $this->isPower ? (string) round($value) : $pace->value(1000 / $value);
        $row = fn (string $label, float $value, float $heartRate, float $ratio): array => [
            'cells' => array_map(static fn (string $content): array => [
                'content' => $content,
            ], [$label, $output($value), (string) round($heartRate), number_format($this->inUnit($ratio), 2, ',', '')]),
        ];

        $this->TableData = [
            'header' => [
                [
                    'content' => '',
                ],
                [
                    'content' => $this->isPower ? 'W' : 'GAP',
                    'title' => $this->isPower ? $this->translator->trans('Power') : $this->translator->trans('Grade adjusted pace'),
                ],
                [
                    'content' => 'bpm',
                    'title' => $this->translator->trans('Heart rate'),
                ],
                [
                    'content' => $this->unit(),
                ],
            ],
            'bodies' => [[
                'rows' => [
                    $row($this->translator->trans('First half'), $this->decoupling->firstOutput, $this->decoupling->firstHeartRate, $this->decoupling->firstOutputPerHeartRate()),
                    $row($this->translator->trans('Second half'), $this->decoupling->secondOutput, $this->decoupling->secondHeartRate, $this->decoupling->secondOutputPerHeartRate()),
                ],
            ]],
        ];
    }

    protected function setPlot(): void
    {
        $first = $this->decoupling->firstOutputPerHeartRate();
        $half = intdiv($this->decoupling->duration, 2);
        $end = $this->decoupling->duration;
        $point = fn (int $seconds, ?float $value): array => [1000 * $seconds, $value === null ? null : round($this->inUnit($value), 3)];
        $id = 'decoupling_' . $this->Context->activity()->id();

        $this->Plot = new ActivityChart('decoupling', $id, new ChartDefinition($id, 600, 190, [
            'tooltipLabel' => $this->translator->trans('at'),
            'min' => 0,
            'endsWithData' => true,
            'formatter' => [
                'kind' => 'duration',
            ],
        ], [[
            'formatter' => [
                'unit' => $this->isPower ? $this->unit() : $this->distanceUnit()->elevationUnit(),
                'decimals' => 2,
            ],
        ]], [[
            'name' => $this->isPower ? $this->translator->trans('Power per heart rate') : $this->translator->trans('Distance per heartbeat'),
            'color' => ChartColor::Zone3,
            'data' => array_map($point, array_keys($this->decoupling->outputPerHeartRate), $this->decoupling->outputPerHeartRate),
        ], [
            'name' => $this->translator->trans('Average'),
            'color' => ChartColor::Primary,
            'data' => [$point(0, $first), $point($half, $first), $point($half, null), $point($half, $this->decoupling->secondOutputPerHeartRate()), $point($end, $this->decoupling->secondOutputPerHeartRate())],
        ], [
            'name' => '−' . self::GOOD_BELOW . "\u{A0}%",
            'color' => ChartColor::Muted,
            'dotted' => true,
            'data' => [$point($half, $first * (1 - self::GOOD_BELOW / 100)), $point($end, $first * (1 - self::GOOD_BELOW / 100))],
        ]]));
    }

    /**
     * @param float $ratio [m/s per bpm or W per bpm]
     * @return float [m or ft per heartbeat, W per bpm]
     */
    private function inUnit(float $ratio): float
    {
        return match (true) {
            $this->isPower => $ratio,
            $this->distanceUnit()->isImperial() => self::SECONDS_PER_MINUTE * $ratio * DistanceUnitSystem::FEET_MULTIPLIER / 1000,
            default => self::SECONDS_PER_MINUTE * $ratio,
        };
    }

    private function unit(): string
    {
        return $this->isPower ? 'W/bpm' : $this->distanceUnit()->elevationUnit() . '/' . $this->translator->trans('beat');
    }

    private function distanceUnit(): DistanceUnitSystem
    {
        return $this->Context->viewSettings()->distanceUnitSystem();
    }
}
