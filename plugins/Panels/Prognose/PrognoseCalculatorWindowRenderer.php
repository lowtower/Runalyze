<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Prognose;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Distance;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceUnit;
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
        private PrognoseCalculatorResultTableRenderer $resultTableRenderer,
        private PrognoseCalculatorModelHintRenderer $modelHintRenderer,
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
        AbstractPaceUnit $paceUnit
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

        $resultTable = $this->resultTableRenderer->render($rows, $prognosis->areValuesValid());
        $resultTable .= $this->modelHintRenderer->render($input['model'], $prognosis);

        $infoLines = $this->buildInfoLines($topResults, $currentShape, $marathonShape, $unitSystem);

        $input['best-result-km'] = new Distance($this->translator, (float) ($input['best-result-km'] ?? 0), $unitSystem)->string(false, self::DISTANCE_PRECISION);
        $input['second-best-result-km'] = new Distance($this->translator, (float) ($input['second-best-result-km'] ?? 0), $unitSystem)->string(false, self::DISTANCE_PRECISION);

        return $this->twig->render('@Prognose/calculator_form.html.twig', [
            'input' => $input,
            'distance_unit' => $unitSystem->distanceUnit(),
            'info_lines' => $infoLines,
            'result_table' => $resultTable,
        ]);
    }

    /**
     * @param list<TopResult> $topResults
     *
     * @return array<string, string>
     */
    private function buildInfoLines(array $topResults, float $currentShape, int $marathonShape, DistanceUnitSystem $unitSystem): array
    {
        $infoLines = [
            'vo2max' => $this->translator->trans('Your current effective VO2max:') . ' ' . $currentShape . '. '
                . $this->translator->trans('Your current marathon shape:') . ' ' . $marathonShape . ' %.',
        ];

        if (count($topResults) >= 2) {
            $resultLine = sprintf(
                $this->translator->trans('%s in %s <small>(%s)</small> and %s in %s <small>(%s)</small>'),
                new Distance($this->translator, $topResults[0]['distance'], $unitSystem)->string(),
                Duration::format($topResults[0]['s']),
                new LocalTime($topResults[0]['time'])->format('d.m.Y'),
                new Distance($this->translator, $topResults[1]['distance'], $unitSystem)->string(),
                Duration::format($topResults[1]['s']),
                new LocalTime($topResults[1]['time'])->format('d.m.Y')
            );
        } elseif (count($topResults) === 1) {
            $resultLine = sprintf(
                $this->translator->trans('%s in %s <small>(%s)</small>'),
                new Distance($this->translator, $topResults[0]['distance'], $unitSystem)->string(),
                Duration::format($topResults[0]['s']),
                new LocalTime($topResults[0]['time'])->format('d.m.Y')
            );
        } else {
            $resultLine = $this->translator->trans('none');
        }

        $infoLines['robert-bock'] = $this->translator->trans('Your two best results:') . ' ' . $resultLine;

        return $infoLines;
    }
}
