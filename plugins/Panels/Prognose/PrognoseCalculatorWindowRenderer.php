<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Prognose;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Distance;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * @phpstan-import-type TopResult from TrainingRepository
 */
final readonly class PrognoseCalculatorWindowRenderer
{
    private const int DISTANCE_PRECISION = 2;

    public function __construct(
        private PrognoseCalculatorFormInput $formInput,
        private PrognoseCalculatorModelFactory $modelFactory,
        private PrognoseCalculatorPredictionRows $predictionRows,
        private PrognoseCalculatorModelHints $modelHints,
        private Environment $twig,
        private TranslatorInterface $translator
    ) {}

    /**
     * @param list<TopResult> $topResults
     * @param list<float|int> $configuredDistances
     * @param array<string, mixed> $submittedInput
     */
    public function render(
        Account $account,
        int $runningSportId,
        array $topResults,
        array $configuredDistances,
        array $submittedInput,
        float $currentShape,
        int $marathonShape,
        DistanceUnitSystem $unitSystem,
        PaceUnit $paceUnit
    ): string {
        $input = $this->formInput->prepare(
            $submittedInput,
            $topResults,
            $configuredDistances,
            $currentShape,
            $marathonShape,
            $unitSystem
        );

        $input['model'] = $this->modelFactory->normalizeModel((string) ($input['model'] ?? ''));
        $prognosis = $this->modelFactory->create($input);

        $distances = array_map(
            static fn (string $value): float|string => $unitSystem->isImperial()
                ? round((float) $value / DistanceUnitSystem::MILE_MULTIPLIER, self::DISTANCE_PRECISION)
                : $value,
            array_map(trim(...), explode(',', (string) ($input['distances'] ?? '')))
        );

        $rows = $this->predictionRows->calculate(
            $account,
            $runningSportId,
            $distances,
            $prognosis,
            $paceUnit,
            $unitSystem
        );

        $input['best-result-km'] = new Distance($this->translator, (float) ($input['best-result-km'] ?? 0), $unitSystem)->string(false, self::DISTANCE_PRECISION);
        $input['second-best-result-km'] = new Distance($this->translator, (float) ($input['second-best-result-km'] ?? 0), $unitSystem)->string(false, self::DISTANCE_PRECISION);

        return $this->twig->render('@Prognose/calculator_form.html.twig', [
            'input' => $input,
            'distance_unit' => $unitSystem->distanceUnit(),
            'current_shape' => $currentShape,
            'marathon_shape' => $marathonShape,
            'best_results' => array_map(
                fn (array $topResult): array => $this->bestResult($topResult, $unitSystem),
                array_slice($topResults, 0, 2)
            ),
            'prognoses' => $rows,
            'is_valid' => $prognosis->areValuesValid(),
            'hints' => $this->modelHints->forModel($input['model'], $prognosis),
        ]);
    }

    /**
     * @param TopResult $topResult
     *
     * @return array{distance: string, duration: string, date: string}
     */
    private function bestResult(array $topResult, DistanceUnitSystem $unitSystem): array
    {
        return [
            'distance' => new Distance($this->translator, $topResult['distance'], $unitSystem)->string(),
            'duration' => Duration::format($topResult['s']),
            'date' => new LocalTime($topResult['time'])->format('d.m.Y'),
        ];
    }
}
