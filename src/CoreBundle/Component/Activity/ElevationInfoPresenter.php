<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Elevation;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ElevationMethod;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class ElevationInfoPresenter
{
    public function __construct(
        private TranslatorInterface $translator
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function templateData(ActivityPresentationContext $context, RunalyzeConfigurationList $configuration): array
    {
        $route = $context->route();
        $activity = $context->activity();
        $unit = $configuration->getGeneral()->getDistanceUnitSystem();
        $settings = $configuration->getActivityView();
        $selectedMethod = $settings->getElevationCalculationMethod();
        $threshold = $settings->getElevationCalculationThreshold();
        $linker = new ActivityLinker($activity, $configuration->getGeneral()->getWeekStart());
        $elevations = $route->elevations();
        $ascent = $activity->fitTotalAscent();
        $descent = $activity->fitTotalDescent();

        return [
            'title' => sprintf($this->translator->trans('Elevation calculation for: %s'), $context->titleWithComment()),
            'manual_value' => $this->format($activity->elevation(), $unit),
            'calculated_value' => $this->format($route->elevation(), $unit),
            'lowest_point' => $this->format($elevations === [] ? 0 : (int) min($elevations), $unit),
            'highest_point' => $this->format($elevations === [] ? 0 : (int) max($elevations), $unit),
            'gradient' => html_entity_decode($context->dataview()->gradientInPercent(), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'ascent' => $this->format($route->elevationUp(), $unit),
            'descent' => $this->format($route->elevationDown(), $unit),
            'fit_ascent' => $this->format($ascent, $unit),
            'fit_descent' => $this->format($descent, $unit),
            'has_fit_values' => $ascent > 0 || $descent != 0,
            'apply_url' => $activity->elevation() !== $route->elevation() ? $linker->urlToElevationInfo('use-calculated-value=true') : null,
            'thresholds' => range(1, 10),
            'algorithms' => $this->algorithmRows($elevations, $unit, $selectedMethod, $threshold),
            'original_algorithms' => $route->hasCorrectedElevations() && $route->hasOriginalElevations()
                ? $this->algorithmRows($route->elevationsOriginal(), $unit, $selectedMethod, $threshold)
                : [],
            'corrected' => $route->hasCorrectedElevations(),
            'correction_source' => $route->elevationsSource(),
            'barometric' => (bool) $route->altitudeBarometric(),
            'correction_url' => $linker->urlToElevationCorrection(),
        ];
    }

    /**
     * @param array<mixed> $elevations
     * @return list<array{label: string, cells: list<array{value: string, selected: bool, colspan: int}>}>
     */
    private function algorithmRows(array $elevations, DistanceUnitSystem $unit, ElevationMethod $selectedMethod, int $selectedThreshold): array
    {
        $rows = [];
        foreach ([ElevationMethod::NONE, ElevationMethod::THRESHOLD, ElevationMethod::DOUGLAS_PEUCKER, ElevationMethod::REUMANN_WITKAM] as $algorithm) {
            $method = new ElevationMethod($this->translator);
            $method->set($algorithm);
            $calculator = new ElevationProfileCalculator($elevations, $method, $selectedThreshold);
            $cells = [];

            foreach ($algorithm === ElevationMethod::NONE ? [$selectedThreshold] : range(1, 10) as $threshold) {
                $calculator->setThreshold($threshold);
                $calculator->calculate();
                $cells[] = [
                    'value' => $this->format($calculator->totalElevation(), $unit),
                    'selected' => $selectedMethod->value() === $algorithm && $selectedThreshold === $threshold,
                    'colspan' => $algorithm === ElevationMethod::NONE ? 10 : 1,
                ];
            }

            $rows[] = [
                'label' => $method->valueAsLongString(),
                'cells' => $cells,
            ];
        }

        return $rows;
    }

    private function format(?int $meters, DistanceUnitSystem $unit): string
    {
        return html_entity_decode(Elevation::format($meters, true, $unit), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
