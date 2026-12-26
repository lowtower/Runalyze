<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Model\Prognosis;

/**
 * Prognosis model selection.
 *
 * Replaces the model switch of the former plugin panel method `prepareForPrognosis()`.
 */
class PrognosisModel
{
    /**
     * @param string $model prognosis model, one of `vo2max`, `cpp`, `steffny`, `cameron`
     * @param list<array{distance: float, s: float, ...}> $topResults rows as returned by TrainingRepository::findTopResults()
     * @param float $vo2maxShape current effective VO2max shape [ml/kg/min]
     * @param int $basicEndurance current basic endurance [%]
     * @param bool $useBasicEndurance use the basic endurance factor for long distances (VO2max model only)
     */
    public function __construct(
        private readonly string $model,
        private readonly array $topResults,
        private readonly float $vo2maxShape,
        private readonly int $basicEndurance,
        private readonly bool $useBasicEndurance
    ) {}

    public function getPrognosisObject(): PrognosisInterface
    {
        $first = $this->topResults[0] ?? [
            'distance' => 0.0,
            's' => 0.0,
        ];
        $second = $this->topResults[1] ?? [
            'distance' => 0.0,
            's' => 0.0,
        ];

        return match ($this->model) {
            'cpp' => new Bock($first['distance'], $first['s'], $second['distance'], $second['s']),
            'steffny' => new Steffny($first['distance'], $first['s']),
            'cameron' => new Cameron($first['distance'], $first['s']),
            default => new VO2max($this->vo2maxShape, $this->useBasicEndurance ? $this->basicEndurance : null),
        };
    }
}
