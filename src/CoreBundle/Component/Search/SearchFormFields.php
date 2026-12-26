<?php

namespace Runalyze\Bundle\CoreBundle\Component\Search;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\Humidity;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\Pressure;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherCondition;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetKey;
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Builds the field definitions for the activity search form as a plain array
 * to be consumed by templates/my/search.html.twig, replacing the legacy
 * SearchFormular.
 */
class SearchFormFields
{
    /**
     * @param array<string, array<int, string>> $options
     * @param array<string, mixed> $filters
     */
    public function __construct(
        private readonly RunalyzeConfigurationList $configuration,
        private readonly array $options,
        private readonly array $filters,
        private readonly TranslatorInterface $translator
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function fields(): array
    {
        return [$this->sportField(), $this->timeRangeField(), $this->sortField(), $this->chosenField('typeid', $this->options['type'], $this->translator->trans('Type'), $this->translator->trans('Choose activity type(s)')), $this->weatherField(), $this->chosenField('equipmentid', $this->options['equipment'], $this->translator->trans('Equipment'), $this->translator->trans('Choose equipment')), $this->chosenField('tagid', $this->options['tag'], $this->translator->trans('Tag'), $this->translator->trans('Choose tag')), $this->notesField(), $this->numericConditionField('distance', $this->translator->trans('Distance'), $this->configuration->getGeneral()->getDistanceUnitSystem()->distanceUnit()), $this->numericConditionField('elevation', $this->translator->trans('Elevation'), $this->configuration->getGeneral()->getDistanceUnitSystem()->elevationUnit()), $this->stringConditionField('route', $this->translator->trans('Route')), $this->durationConditionField('s', $this->translator->trans('Duration')), $this->numericConditionField('gradient', $this->translator->trans('Gradient'), '%'), $this->stringConditionField('title', $this->translator->trans('Title')), $this->numericConditionField('pace', $this->translator->trans('Pace'), '/km'), $this->numericConditionField('cadence', $this->translator->trans('Cadence'), 'spm'), $this->stringConditionField('partner', $this->translator->trans('Partner')), $this->numericConditionField('pulse_avg', $this->translator->trans('avg. HR'), 'bpm'), $this->numericConditionField('stride_length', $this->translator->trans('Stride length'), $this->configuration->getGeneral()->getDistanceUnitSystem()->strideLengthUnit()), $this->booleanField('is_public', $this->translator->trans('Is public')), $this->numericConditionField('pulse_max', $this->translator->trans('max. HR'), 'bpm'), $this->numericConditionField('power', $this->translator->trans('Power'), 'W'), $this->booleanField('is_race', $this->translator->trans('Is race')), $this->numericConditionField('pulse_avg_active', $this->translator->trans('avg. HR') . ' active', 'bpm'), $this->numericConditionField(
            $this->configuration->getVO2max()->useCorrectionForElevation() ? 'vo2max_with_elevation' : 'vo2max',
            'VO2max'
        ), $this->numericConditionField('vertical_oscillation', $this->translator->trans('Vertical oscillation'), 'cm'), $this->booleanField('use_vo2max', $this->translator->trans('Uses VO2max')), $this->numericConditionField('trimp', $this->translator->trans('TRIMP')), $this->numericConditionField('vertical_ratio', $this->translator->trans('Vertical ratio'), '%'), $this->booleanField('is_track', $this->translator->trans('Track')), $this->numericConditionField('rpe', $this->translator->trans('RPE')), $this->numericConditionField('groundcontact', $this->translator->trans('Ground contact'), 'ms'), $this->numericConditionField('temperature', $this->translator->trans('Temperature'), $this->configuration->getGeneral()->getTemperatureUnit()->unit()), $this->numericConditionField('kcal', $this->translator->trans('Energy'), $this->configuration->getGeneral()->getEnergyUnit()->unit()), $this->numericConditionField('groundcontact_balance', $this->translator->trans('Ground Contact Balance'), 'L%'), $this->numericConditionField('wind_speed', $this->translator->trans('Wind Speed'), $this->configuration->getUnitSystem()->getWindSpeedUnit()->getAppendix()), $this->numericConditionField('fit_performance_condition', $this->translator->trans('Performance condition')), $this->numericConditionField('fit_training_effect', $this->translator->trans('(Aerob) Training Effect')), $this->numericConditionField('humidity', $this->translator->trans('Humidity'), new Humidity(translator: $this->translator)->unit()), $this->numericConditionField('fit_vo2max_estimate', 'VO2max (laut Datei)'), $this->numericConditionField('fit_recovery_time', DatasetKey::FitRecoveryTime->column($this->translator)->label(), 'h'), $this->numericConditionField('pressure', $this->translator->trans('Pressure'), new Pressure(translator: $this->translator)->unit()), $this->numericConditionField('climb_score', $this->translator->trans('Climb Score')), $this->numericConditionField('percentage_hilly', $this->translator->trans('Percentage Hilly'), '%'), $this->numericConditionField('avg_respiration_rate', 'Respiration rate', 'brpm'), $this->multiEditorField(), $this->resultsPerPageField(), $this->submitField()];
    }

    /**
     * @return array<string, mixed>
     */
    private function sportField(): array
    {
        $options = $this->options['sport'];

        return [
            'kind' => 'multiselect',
            'name' => 'sportid',
            'label' => $this->translator->trans('Sport') . $this->shortLinksForSportField(),
            'layout' => 'w100 with33erLabel',
            'options' => $options,
            'selected' => isset($this->filters['sportid']) ? $this->filterArray('sportid') : array_map(strval(...), array_keys($options)),
            'placeholder' => $this->translator->trans('Choose sport(s)'),
        ];
    }

    private function shortLinksForSportField(): string
    {
        $code = '<span class="link chosen-select-all" data-target="sportid">' . $this->translator->trans('all') . '</span>';
        $code .= ' | ';
        $code .= '<span class="link chosen-select-none" data-target="sportid">' . $this->translator->trans('none') . '</span>';

        return '<span class="right small">' . $code . '&nbsp;</span>';
    }

    /**
     * @return array<string, mixed>
     */
    private function weatherField(): array
    {
        $options = [];

        foreach (WeatherCondition::cases() as $condition) {
            $options[$condition->value] = $condition->trans($this->translator);
        }

        return [
            'kind' => 'multiselect',
            'name' => 'weatherid',
            'label' => $this->translator->trans('Weather'),
            'layout' => 'w50 with33erLabel',
            'options' => $options,
            'selected' => $this->filterArray('weatherid'),
            'placeholder' => $this->translator->trans('Choose weather conditions'),
        ];
    }

    /**
     * @param array<int, string> $options
     * @return array<string, mixed>
     */
    private function chosenField(string $name, array $options, string $label, string $placeholder): array
    {
        return [
            'kind' => 'multiselect',
            'name' => $name,
            'label' => $label,
            'layout' => 'w50 with33erLabel',
            'options' => $options,
            'selected' => $this->filterArray($name),
            'placeholder' => $placeholder,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function timeRangeField(): array
    {
        return [
            'kind' => 'time_range',
            'label' => $this->translator->trans('Time range'),
            'layout' => 'w50 with33erLabel',
            'from' => $this->filterString('date-from') ?? '',
            'to' => $this->filterString('date-to') ?? '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sortField(): array
    {
        return [
            'kind' => 'sort',
            'label' => $this->translator->trans('Sorting'),
            'layout' => 'w50 with33erLabel',
            'byOptions' => $this->sortByOptions(),
            'bySelected' => $this->filterString('search-sort-by'),
            'orderOptions' => [
                'DESC' => $this->translator->trans('descending'),
                'ASC' => $this->translator->trans('ascending'),
            ],
            'orderSelected' => $this->filterString('search-sort-order'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function sortByOptions(): array
    {
        $options = [];

        foreach ($this->sortByOptionIds() as $option) {
            if (is_array($option)) {
                $options[$option[0]] = $option[1];
            } else {
                $column = $option->column($this->translator);
                foreach ($column->fields() as $field) {
                    $options[$field] = $column->label();
                }
            }
        }

        return $options;
    }

    /**
     * @return list<array{0: string, 1: string}|DatasetKey>
     */
    private function sortByOptionIds(): array
    {
        return [
            ['time', $this->translator->trans('Date')],
            DatasetKey::Distance,
            DatasetKey::Duration,
            ['pace', $this->translator->trans('Pace')],
            DatasetKey::ElapsedTime,
            DatasetKey::Elevation,
            ['gradient', $this->translator->trans('Gradient')],
            DatasetKey::ClimbScore,
            DatasetKey::PercentageHilly,
            DatasetKey::HeartrateAverage,
            DatasetKey::HeartrateMaximum,
            DatasetKey::Trimp,
            DatasetKey::RPE,
            DatasetKey::Energy,
            ['vo2max', DatasetKey::VO2maxValue->column($this->translator)->label()],
            DatasetKey::Power,
            DatasetKey::Cadence,
            DatasetKey::StrideLength,
            DatasetKey::Groundcontact,
            DatasetKey::GroundcontactBalance,
            DatasetKey::VerticalOscillation,
            DatasetKey::VerticalRatio,
            ['flight_time', $this->translator->trans('Flight time')],
            ['flight_ratio', $this->translator->trans('Flight ratio')],
            ['avg_impact_gs_left', $this->translator->trans('Impact Gs') . ' (' . $this->translator->trans('left') . ')'],
            ['avg_impact_gs_right', $this->translator->trans('Impact Gs') . ' (' . $this->translator->trans('right') . ')'],
            ['avg_braking_gs_left', $this->translator->trans('Braking Gs') . ' (' . $this->translator->trans('left') . ')'],
            ['avg_braking_gs_right', $this->translator->trans('Braking Gs') . ' (' . $this->translator->trans('right') . ')'],
            ['avg_footstrike_type_left', $this->translator->trans('Footstrike type') . ' (' . $this->translator->trans('left') . ')'],
            ['avg_footstrike_type_right', $this->translator->trans('Footstrike type') . ' (' . $this->translator->trans('right') . ')'],
            ['avg_pronation_excursion_left', $this->translator->trans('Pronation excursion') . ' (' . $this->translator->trans('left') . ')'],
            ['avg_pronation_excursion_right', $this->translator->trans('Pronation excursion') . ' (' . $this->translator->trans('right') . ')'],
            DatasetKey::TotalStrokes,
            DatasetKey::Swolf,
            DatasetKey::FitVO2maxEstimate,
            DatasetKey::FitRecoveryTime,
            DatasetKey::FitHrvAnalysis,
            DatasetKey::FitTrainingEffect,
            DatasetKey::FitPerformanceConditionStart,
            DatasetKey::FitPerformanceConditionEnd,
            DatasetKey::Temperature,
            ['wind_speed', $this->translator->trans('Wind speed')],
            ['wind_deg', $this->translator->trans('Wind direction')],
            DatasetKey::Humidity,
            DatasetKey::AirPressure,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function notesField(): array
    {
        return [
            'kind' => 'input',
            'name' => 'notes',
            'label' => $this->translator->trans('Notes'),
            'layout' => 'w100 with33erLabel',
            'size' => 'full-size',
            'value' => $this->filterString('notes') ?? '',
            'hiddenOperator' => 'like',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function durationConditionField(string $name, string $label): array
    {
        $duration = new Duration($this->filterString($name) ?? '');

        return [
            'kind' => 'condition',
            'name' => $name,
            'label' => $label,
            'layout' => 'w33',
            'size' => 'small-size',
            'unit' => '',
            'value' => $duration->seconds() == 0 ? '' : $duration->string(),
            'operators' => $this->numericOperators(),
            'operator' => $this->filterOperator($name, 'gt'),
            'placeholder' => 'h:mm:ss',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function numericConditionField(string $name, string $label, string $unit = ''): array
    {
        return [
            'kind' => 'condition',
            'name' => $name,
            'label' => $label,
            'layout' => 'w33',
            'size' => 'small-size',
            'unit' => $unit,
            'value' => $this->filterString($name) ?? '',
            'operators' => $this->numericOperators(),
            'operator' => $this->filterOperator($name),
            'placeholder' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stringConditionField(string $name, string $label): array
    {
        return [
            'kind' => 'condition',
            'name' => $name,
            'label' => $label,
            'layout' => 'w33',
            'size' => 'middle-size',
            'unit' => '',
            'value' => $this->filterString($name) ?? '',
            'operators' => $this->stringOperators(),
            'operator' => $this->filterOperator($name),
            'placeholder' => null,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function numericOperators(): array
    {
        return [
            'eq' => '=',
            'gt' => '>',
            'ge' => '≥',
            'le' => '≤',
            'lt' => '<',
            'ne' => '≠',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function stringOperators(): array
    {
        return [
            'eq' => '=',
            'ne' => '≠',
            'like' => '≈',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function booleanField(string $name, string $label): array
    {
        return [
            'kind' => 'select',
            'name' => $name,
            'label' => $label,
            'layout' => 'w33',
            'options' => [
                '' => '',
                '1' => $this->translator->trans('Yes'),
                '0' => $this->translator->trans('No'),
            ],
            'selected' => $this->filterString($name) ?? '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function multiEditorField(): array
    {
        return [
            'kind' => 'checkbox',
            'name' => 'send-to-multi-editor',
            'label' => TooltipRenderer::wrap(
                $this->translator->trans('Send to multi editor'),
                sprintf($this->translator->trans('Our multi editor is limited to a maximum of %d activities.'), SearchResults::MAX_LIMIT_FOR_MULTI_EDITOR),
                TooltipRenderer::POSITION_RIGHT
            ),
            'layout' => 'w33',
            'checked' => ! empty($this->filters['send-to-multi-editor']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resultsPerPageField(): array
    {
        return [
            'kind' => 'select',
            'name' => 'resultsPerPage',
            'label' => $this->translator->trans('Results per page'),
            'layout' => 'w33',
            'options' => [
                '10' => 10,
                '20' => 20,
                '50' => 50,
                '100' => 100,
                '200' => 200,
            ],
            'selected' => '20',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function submitField(): array
    {
        return [
            'kind' => 'submit',
            'layout' => 'w33 c',
            'value' => $this->translator->trans('Search'),
        ];
    }

    private function filterString(string $name): ?string
    {
        if (! isset($this->filters[$name]) || is_array($this->filters[$name])) {
            return null;
        }

        return (string) $this->filters[$name];
    }

    /**
     * @return list<string>
     */
    private function filterArray(string $name): array
    {
        if (! isset($this->filters[$name]) || ! is_array($this->filters[$name])) {
            return [];
        }

        return array_map(strval(...), array_values($this->filters[$name]));
    }

    private function filterOperator(string $name, string $default = 'eq'): string
    {
        if (! isset($this->filters['opt'][$name]) || ! is_string($this->filters['opt'][$name])) {
            return $default;
        }

        return $this->filters['opt'][$name];
    }
}
