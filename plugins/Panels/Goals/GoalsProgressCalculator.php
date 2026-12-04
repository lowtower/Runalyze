<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Goals;

use DateTimeInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class GoalsProgressCalculator
{
    public function __construct(
        private TranslatorInterface $translator
    ) {}

    /**
     * @return list<array<string, int|float|string|bool|null>>
     */
    public function calculate(
        DateTimeInterface $start,
        DateTimeInterface $end,
        DateTimeInterface $today,
        float $distanceSum,
        int $activityCount,
        float $goal,
        bool $showDetails
    ): array {
        $days = 1 + (int) $start->diff($today)->format('%a');
        $duration = 1 + (int) $start->diff($end)->format('%a');
        $remainingDays = $duration - $days;
        $rows = [];

        if ($distanceSum > 0) {
            $rows[] = $this->headline($this->translator->trans('Current'), $distanceSum, $activityCount, true);

            if ($showDetails) {
                $rows[] = $this->line($this->translator->trans('avg.') . ' ' . $this->translator->trans('Day'), $distanceSum / $days);

                if ($days > 7) {
                    $rows[] = $this->line($this->translator->trans('avg.') . ' ' . $this->translator->trans('Week'), 7 * $distanceSum / $days, $activityCount / $days * 7);
                }

                $rows[] = $this->headline($this->translator->trans('Prognosis'), $distanceSum / $days * $duration, $activityCount / $days * $duration);
            }
        }

        if ($goal <= 0) {
            return $rows;
        }

        $rows[] = $this->headline($this->translator->trans('Goal'), $goal);

        if ($distanceSum < $goal) {
            $toGo = $goal - $distanceSum;
            $rows[] = $this->line(sprintf($this->translator->trans('%d days left'), $remainingDays), $toGo);

            if ($showDetails) {
                $rows[] = $this->line($this->translator->trans('avg.') . ' ' . $this->translator->trans('Day'), $remainingDays > 0 ? $toGo / $remainingDays : 0);

                if ($remainingDays > 7) {
                    $rows[] = $this->line($this->translator->trans('avg.') . ' ' . $this->translator->trans('Week'), 7 * $toGo / $remainingDays);
                }
            }
        } else {
            $rows[] = $this->line($this->translator->trans('Goal reached.'));
        }

        $difference = $goal / $duration * $days - $distanceSum;

        if ($showDetails) {
            $rows[] = $this->headline($this->translator->trans('Pace Bunny'), $goal / $duration * $days);
            $rows[] = $this->line($this->translator->trans('avg.') . ' ' . $this->translator->trans('Day'), $goal / $duration);
            $rows[] = $this->line($difference > 0 ? $this->translator->trans('Behind') : $this->translator->trans('Ahead'), abs($difference));
            $rows[] = $this->headline($this->translator->trans('Head 2 Head'));
        }

        $rows[] = $this->bar($this->translator->trans('Me'), $distanceSum, $goal, $difference > 0 ? '#f99' : '#9f9');
        $rows[] = $this->bar($this->translator->trans('Pace&nbsp;Bunny'), $goal / $duration * ($days - 1), $goal, '#ccf', $goal / $duration, '#ddf');

        return $rows;
    }

    /**
     * @return array{name: string, lvl: int, sep: bool, km: float, anz: float}
     */
    private function headline(string $name, float $distance = 0, float $activities = 0, bool $withoutBorder = false): array
    {
        return [
            'name' => $name,
            'lvl' => 1,
            'sep' => ! $withoutBorder,
            'km' => $distance,
            'anz' => $activities,
        ];
    }

    /**
     * @return array{name: string, lvl: int, km: float, anz: float}
     */
    private function line(string $name, float $distance = 0, float $activities = 0): array
    {
        return [
            'name' => $name,
            'lvl' => 2,
            'km' => $distance,
            'anz' => $activities,
        ];
    }

    /**
     * @return array{name: string, type: string, val: float, max: float, color: string, add: ?float, addcolor: ?string}
     */
    private function bar(string $name, float $value, float $max, string $color, ?float $add = null, ?string $addcolor = null): array
    {
        return [
            'name' => $name,
            'type' => 'bar',
            'val' => $value,
            'max' => $max,
            'color' => $color,
            'add' => $add,
            'addcolor' => $addcolor,
        ];
    }
}
