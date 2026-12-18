<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Data\Laps\Laps;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceInTimeFormatUnit;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceUnit;
use Runalyze\Model\Activity\Splits\Entity as Splits;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Util\StringReader;
use Symfony\Contracts\Translation\TranslatorInterface;
use ValueError;

final readonly class LapChartFactory
{
    public function __construct(
        private TranslatorInterface $translator
    ) {}

    public function createComputed(ActivityPresentationContext $context, DistanceUnitSystem $distanceUnit, bool $startAtZero): ActivityChart
    {
        $key = 'laps_computed';
        $id = $key . '_' . $context->activity()->id();
        $trackdata = $context->trackdata();

        if (! $trackdata->has(Trackdata::DISTANCE) || ! $trackdata->has(Trackdata::TIME) || $trackdata->totalDistance() <= 0 || $trackdata->num() < 2) {
            return new ActivityChart($key, $id, null, $this->translator->trans("No GPS-data available. Can't compute laps."));
        }

        $singleDistance = $distanceUnit->distanceToKmFactor();
        $totalDistance = $trackdata->totalDistance();
        $distances = [$singleDistance];

        if ($totalDistance >= 2 * $singleDistance) {
            try {
                $distances = range($singleDistance, $totalDistance, $singleDistance);
            } catch (ValueError) {
                $distances = [$singleDistance];
            }
        }

        $laps = new Laps($this->translator, $context->viewSettings());
        $laps->calculateFrom($distances, $trackdata);

        $count = $laps->num();
        $labels = [];
        $paces = [];

        foreach ($laps->objects() as $index => $lap) {
            $number = $index + 1;
            $labels[] = match (true) {
                $count < 30 => (string) $number,
                $count < 50 => $number % 2 === 1 ? (string) $number : '',
                $count < 100 => $number % 5 === 0 ? (string) $number : '',
                default => $number % 10 === 0 ? (string) $number : '',
            };
            $paces[] = PaceFormatter::secondsPerKilometer($lap->duration()->seconds(), $lap->distance()->kilometer());
        }

        return $this->create(
            $key,
            $id,
            $this->translator->trans('Computed Laps'),
            $context->sport()->getSpeedUnit(),
            $labels,
            $paces,
            $startAtZero,
            PaceFormatter::secondsPerKilometer($context->activity()->duration(), $context->activity()->distance() ?? 0.0)
        );
    }

    public function createManual(ActivityPresentationContext $context, DistanceUnitSystem $distanceUnit, bool $startAtZero): ActivityChart
    {
        $key = 'laps_manual';
        $id = $key . '_' . $context->activity()->id();
        $splits = $context->activity()->splits();

        if (! $splits instanceof Splits || $splits->isEmpty() || $splits->totalDistance() <= 0) {
            return new ActivityChart($key, $id, null, $this->translator->trans('There are no manual laps.'));
        }

        $showInactive = ! $splits->hasActiveLaps(2);
        $distances = [];
        $paces = [];

        foreach ($splits->asArray() as $split) {
            if (($showInactive || $split->isActive()) && $split->distance() > 0) {
                $distances[] = round($split->distance() * $distanceUnit->distanceToPreferredUnitFactor(), 2);
                $paces[] = $split->time() / $split->distance();
            }
        }

        $count = count($paces);
        if ($count === 0) {
            return new ActivityChart($key, $id, null, $this->translator->trans('There are no manual laps.'));
        }

        $unit = $distanceUnit->distanceUnit();
        $labels = array_map(static fn (float $distance): string => match (true) {
            $count > 35 => (string) round($distance, 1),
            $count >= 15 => number_format($distance, 1, '.', ''),
            $count > 10 => $distance . $unit,
            default => $distance . ' ' . $unit,
        }, $distances);

        return $this->create(
            $key,
            $id,
            $this->translator->trans('Manual Laps'),
            $context->sport()->getSpeedUnit(),
            $labels,
            $paces,
            $startAtZero,
            array_sum($paces) / $count,
            new StringReader($context->activity()->title())->findDemandedPace()
        );
    }

    /**
     * @param list<string> $labels
     * @param list<int|float> $paces
     */
    private function create(
        string $key,
        string $id,
        string $name,
        AbstractPaceUnit $unit,
        array $labels,
        array $paces,
        bool $startAtZero,
        float $achieved,
        float $demanded = 0.0
    ): ActivityChart {
        if ($paces === []) {
            return new ActivityChart($key, $id, null);
        }

        $isTime = $unit instanceof AbstractPaceInTimeFormatUnit;
        $data = [];
        $values = [];

        foreach ($paces as $index => $pace) {
            $converted = $unit->fromBaseUnit(round($pace));
            $value = $isTime ? 1000 * round($converted) : round($converted, 1);
            $values[] = $value;
            $data[] = [$index, $value];
        }

        $step = $isTime ? 30000 : 1;
        $min = $startAtZero ? 0 : $step * floor(min($values) / $step);
        $max = $step * ceil(max($values) / $step);
        $markings = [];
        $annotations = [];

        if ($demanded > 0) {
            $markings[] = [
                'axis' => 'y',
                'from' => round($unit->fromBaseUnit($demanded) * ($isTime ? 1000 : 1)),
                'color' => 'rgb(180,0,0)',
            ];
        }

        if ($achieved > 0) {
            $average = round($unit->fromBaseUnit($achieved) * ($isTime ? 1000 : 1));
            $markings[] = [
                'axis' => 'y',
                'from' => $average,
                'color' => 'rgb(0,180,0)',
            ];
            $annotations[] = [
                'x' => 0,
                'y' => $average,
                'text' => $this->translator->trans('avg:') . ' ' . new PaceFormatter($unit)->value($achieved),
                'offsetX' => -40,
                'offsetY' => -7,
            ];
        }

        return new ActivityChart($key, $id, new ChartDefinition(
            $id,
            600,
            190,
            [
                'type' => 'category',
                'categories' => $labels,
            ],
            [[
                'min' => $min,
                'max' => max($min + $step, $max),
                'minInterval' => $step,
                'formatter' => $isTime ? [
                    'kind' => 'duration',
                ] : [
                    'unit' => $unit->getAppendix(),
                    'decimals' => 1,
                ],
            ]],
            [[
                'name' => $name,
                'type' => 'bar',
                'data' => $data,
                'markings' => $markings,
                'annotations' => $annotations,
            ]],
            showLegend: false
        ));
    }
}
