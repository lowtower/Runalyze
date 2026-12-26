<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Prognose;

use App\Component\Activity\PaceFormatter;
use App\Component\Activity\Value\Distance;
use App\Component\Activity\Value\Duration;
use App\Component\Configuration\Parameter\DistanceUnitSystem;
use App\Component\Date\LocalTime;
use App\Component\Running\DanielsGilbertFormula;
use App\Component\Unit\PaceUnit;
use App\Entity\Account;
use App\Model\Prognosis\PrognosisInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class PrognoseCalculatorPredictionRows
{
    public function __construct(
        private PrognoseCalculatorPersonalBestProvider $personalBestProvider,
        private TranslatorInterface $translator
    ) {}

    /**
     * @param list<float|string> $distances Distances in kilometers
     *
     * @return list<array<string, int|string|null>>
     */
    public function calculate(
        Account $account,
        int $runningSportId,
        array $distances,
        PrognosisInterface $prognosis,
        PaceUnit $paceUnit,
        DistanceUnitSystem $distanceUnitSystem
    ): array {
        if (! $prognosis->areValuesValid()) {
            return [];
        }

        $personalBests = $this->personalBestProvider->findForDistances($account, $runningSportId, $distances);
        $formatter = new PaceFormatter($paceUnit);
        $formula = new DanielsGilbertFormula();
        $rows = [];

        foreach ($distances as $kilometers) {
            $distance = (float) $kilometers;
            $seconds = $prognosis->getSeconds($distance) ?? 0.0;
            $personalBest = $personalBests[sprintf('%.2f', $distance)] ?? null;
            $personalBestSeconds = $personalBest['seconds'] ?? 0.0;

            $formattedDistance = new Distance($this->translator, $distance, $distanceUnitSystem)->stringAuto();

            if (str_ends_with($formattedDistance, 'm') && ! str_ends_with($formattedDistance, 'km')) {
                $formattedDistance = substr($formattedDistance, 0, -1) . "\u{00A0}m";
            }

            $rows[] = [
                'distance' => $formattedDistance,
                'prognosis' => $seconds > 0 ? Duration::format($seconds) : '-',
                'prognosis-pace' => $formatter->format(PaceFormatter::secondsPerKilometer($seconds, $distance)),
                'prognosis-vo2max' => $seconds > 0 ? number_format($formula->estimateFromRaceResult($distance, $seconds), 2) : '-',
                'diff' => $personalBest === null || $seconds == 0
                    ? '-'
                    : ($personalBestSeconds > $seconds ? '+ ' : '- ')
                        . Duration::format(abs(round($personalBestSeconds - $seconds))),
                'diff-class' => $personalBestSeconds > $seconds ? 'plus' : 'minus',
                'pb' => $personalBestSeconds > 0 ? Duration::format($personalBestSeconds) : '-',
                'pb-pace' => $personalBestSeconds > 0
                    ? $formatter->format(PaceFormatter::secondsPerKilometer($personalBestSeconds, $distance))
                    : '-',
                'pb-vo2max' => $personalBestSeconds > 0 ? number_format($formula->estimateFromRaceResult($distance, $personalBestSeconds), 2) : '-',
                'pb-date' => $personalBest === null ? null : new LocalTime($personalBest['timestamp'])->format('d.m.Y'),
                'pb-activity-id' => $personalBest['activity_id'] ?? null,
            ];
        }

        return $rows;
    }
}
