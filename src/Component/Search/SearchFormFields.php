<?php

namespace App\Component\Search;

use App\Component\Activity\Value\Duration;
use App\Component\Activity\Weather\Humidity;
use App\Component\Activity\Weather\Pressure;
use App\Component\Activity\Weather\WeatherCondition;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Dataset\DatasetKey;
use App\Component\Unit\PaceUnit;
use DateTimeImmutable;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Builds the field definitions for templates/search/index.html.twig.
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
     * @return list<array<string, mixed>>
     */
    public function mainFields(): array
    {
        return [
            $this->sportField(),
            $this->timeRangeField(),
            $this->sortField(),
            $this->multiSelectField('typeid', $this->options['type'], $this->translator->trans('Type'), $this->translator->trans('Choose activity type(s)')),
            $this->multiSelectField('equipmentid', $this->options['equipment'], $this->translator->trans('Equipment'), $this->translator->trans('Choose equipment')),
            $this->multiSelectField('tagid', $this->options['tag'], $this->translator->trans('Tag'), $this->translator->trans('Choose tag')),
            $this->stringConditionField('title', $this->translator->trans('Title'), 'like'),
            $this->notesField(),
        ];
    }

    /**
     * Without a selected sport, the filter of the activity list contains all of them.
     *
     * @return list<array<string, mixed>>
     */
    public function filterFields(): array
    {
        return [
            $this->multiSelectField('sportid', $this->options['sport'], $this->translator->trans('Sport'), $this->translator->trans('Choose sport(s)')),
            ...array_slice($this->mainFields(), 1),
        ];
    }

    /**
     * @return list<array{label: string, text: string, names: list<string>}>
     */
    public function activeFilters(): array
    {
        $filters = [];
        foreach ([...$this->filterFields(), ...array_merge(...array_column($this->sections(), 'fields'))] as $field) {
            $text = $this->textForFilter($field);
            if ($text !== '') {
                $filters[] = [
                    'label' => $field['label'],
                    'text' => $text,
                    'names' => match ($field['kind']) {
                        'time_range' => ['date-from', 'date-to'],
                        'sort' => ['search-sort-by', 'search-sort-order'],
                        default => [$field['name']],
                    },
                ];
            }
        }

        return $filters;
    }

    /**
     * @param array<string, mixed> $field
     */
    private function textForFilter(array $field): string
    {
        return match ($field['kind']) {
            'multiselect' => implode(', ', array_intersect_key($field['options'], array_flip($field['selected']))),
            'time_range' => $this->textForTimeRange($field['from'], $field['to']),
            'sort' => $field['bySelected'] === null && $field['orderSelected'] === null ? '' : ($field['byOptions'][$field['bySelected'] ?? 'time'] ?? '')
                . ', ' . ($field['orderOptions'][$field['orderSelected'] ?? 'DESC'] ?? $field['orderOptions']['DESC']),
            'condition' => $field['value'] === '' ? '' : trim(($field['operators'][$field['operator']] ?? '=') . ' ' . $field['value'] . ' ' . $field['unit']),
            'select' => $field['selected'] === '' ? '' : ($field['options'][$field['selected']] ?? ''),
            default => $field['value'],
        };
    }

    private function textForTimeRange(string $from, string $to): string
    {
        [$from, $to] = array_map(
            static fn (string $date): string => (DateTimeImmutable::createFromFormat('!Y-m-d', $date) ?: null)?->format('d.m.Y') ?? $date,
            [$from, $to]
        );

        return match (true) {
            $from !== '' && $to !== '' => $from . ' – ' . $to,
            $from !== '' => '≥ ' . $from,
            $to !== '' => '≤ ' . $to,
            default => '',
        };
    }

    /**
     * Conditions grouped by topic. A section is expanded if one of its fields is used.
     *
     * @return list<array{id: string, title: string, expanded: bool, fields: list<array<string, mixed>>}>
     */
    public function sections(): array
    {
        return [
            $this->section('activity', $this->translator->trans('Activity'), $this->activityFields()),
            $this->section('route', $this->translator->trans('Route'), $this->routeFields()),
            $this->section('load', $this->translator->trans('Load'), $this->loadFields()),
            $this->section('running-dynamics', $this->translator->trans('Running dynamics'), $this->runningDynamicsFields()),
            $this->section('weather', $this->translator->trans('Weather'), $this->weatherFields()),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function outputFields(): array
    {
        return [$this->resultsPerPageField(), $this->multiEditorField()];
    }

    /**
     * @param list<array<string, mixed>> $fields
     * @return array{id: string, title: string, expanded: bool, fields: list<array<string, mixed>>}
     */
    private function section(string $id, string $title, array $fields): array
    {
        return [
            'id' => 'search-' . $id,
            'title' => $title,
            'expanded' => array_any($fields, static fn (array $field): bool => ! in_array($field['value'] ?? $field['selected'], ['', []], true)),
            'fields' => $fields,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function activityFields(): array
    {
        return [
            $this->numericConditionField('distance', $this->translator->trans('Distance'), $this->configuration->getGeneral()->getDistanceUnitSystem()->distanceUnit()),
            $this->durationConditionField('s', $this->translator->trans('Duration')),
            $this->numericConditionField('pace', $this->translator->trans('Pace'), PaceUnit::SecondsPerKilometer->getAppendix()),
            $this->stringConditionField('partner', $this->translator->trans('Partner')),
            $this->booleanField('is_race', $this->translator->trans('Is race')),
            $this->booleanField('is_public', $this->translator->trans('Is public')),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function routeFields(): array
    {
        return [
            $this->stringConditionField('route', $this->translator->trans('Route')),
            $this->numericConditionField('elevation', $this->translator->trans('Elevation'), $this->configuration->getGeneral()->getDistanceUnitSystem()->elevationUnit()),
            $this->numericConditionField('gradient', $this->translator->trans('Gradient'), '%'),
            $this->numericConditionField('climb_score', $this->translator->trans('Climb Score')),
            $this->numericConditionField('percentage_hilly', $this->translator->trans('Percentage Hilly'), '%'),
            $this->booleanField('is_track', $this->translator->trans('Track')),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadFields(): array
    {
        return [
            $this->numericConditionField('pulse_avg', $this->translator->trans('avg. HR'), 'bpm'),
            $this->numericConditionField('pulse_max', $this->translator->trans('max. HR'), 'bpm'),
            $this->numericConditionField('pulse_avg_active', $this->translator->trans('avg. HR (active)'), 'bpm'),
            $this->numericConditionField('avg_respiration_rate', $this->translator->trans('Respiration rate'), 'brpm'),
            $this->numericConditionField('trimp', $this->translator->trans('TRIMP')),
            $this->numericConditionField('rpe', $this->translator->trans('RPE')),
            $this->numericConditionField('kcal', $this->translator->trans('Energy'), $this->configuration->getGeneral()->getEnergyUnit()->unit()),
            $this->numericConditionField($this->configuration->getVO2max()->useCorrectionForElevation() ? 'vo2max_with_elevation' : 'vo2max', 'VO2max'),
            $this->booleanField('use_vo2max', $this->translator->trans('Uses VO2max')),
            $this->numericConditionField('fit_vo2max_estimate', DatasetKey::FitVO2maxEstimate->column($this->translator)->label()),
            $this->numericConditionField('fit_recovery_time', DatasetKey::FitRecoveryTime->column($this->translator)->label(), 'h'),
            $this->numericConditionField('fit_training_effect', $this->translator->trans('(Aerob) Training Effect')),
            $this->numericConditionField('fit_performance_condition', $this->translator->trans('Performance condition')),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function runningDynamicsFields(): array
    {
        return [
            $this->numericConditionField('cadence', $this->translator->trans('Cadence'), 'spm'),
            $this->numericConditionField('stride_length', $this->translator->trans('Stride length'), $this->configuration->getGeneral()->getDistanceUnitSystem()->strideLengthUnit()),
            $this->numericConditionField('power', $this->translator->trans('Power'), 'W'),
            $this->numericConditionField('groundcontact', $this->translator->trans('Ground contact'), 'ms'),
            $this->numericConditionField('groundcontact_balance', $this->translator->trans('Ground Contact Balance'), 'L%'),
            $this->numericConditionField('vertical_oscillation', $this->translator->trans('Vertical oscillation'), 'cm'),
            $this->numericConditionField('vertical_ratio', $this->translator->trans('Vertical ratio'), '%'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function weatherFields(): array
    {
        return [
            $this->weatherField(),
            $this->numericConditionField('temperature', $this->translator->trans('Temperature'), $this->configuration->getGeneral()->getTemperatureUnit()->unit()),
            $this->numericConditionField('wind_speed', $this->translator->trans('Wind Speed'), $this->configuration->getUnitSystem()->getWindSpeedUnit()->getAppendix()),
            $this->numericConditionField('humidity', $this->translator->trans('Humidity'), new Humidity(translator: $this->translator)->unit()),
            $this->numericConditionField('pressure', $this->translator->trans('Pressure'), new Pressure(translator: $this->translator)->unit()),
        ];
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
            'label' => $this->translator->trans('Sport'),
            'hasSelectAllLinks' => true,
            'options' => $options,
            'selected' => isset($this->filters['sportid']) ? $this->filterArray('sportid') : array_map(strval(...), array_keys($options)),
            'placeholder' => $this->translator->trans('Choose sport(s)'),
        ];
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
            'options' => $options,
            'selected' => $this->filterArray('weatherid'),
            'placeholder' => $this->translator->trans('Choose weather conditions'),
        ];
    }

    /**
     * @param array<int, string> $options
     * @return array<string, mixed>
     */
    private function multiSelectField(string $name, array $options, string $label, string $placeholder): array
    {
        return [
            'kind' => 'multiselect',
            'name' => $name,
            'label' => $label,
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
    private function stringConditionField(string $name, string $label, string $defaultOperator = 'eq'): array
    {
        return [
            'kind' => 'condition',
            'name' => $name,
            'label' => $label,
            'unit' => '',
            'value' => $this->filterString($name) ?? '',
            'operators' => $this->stringOperators(),
            'operator' => $this->filterOperator($name, $defaultOperator),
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
            'label' => $this->translator->trans('Send to multi editor'),
            'tooltip' => sprintf($this->translator->trans('Our multi editor is limited to a maximum of %d activities.'), SearchResults::MAX_LIMIT_FOR_MULTI_EDITOR),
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
            'options' => [
                '10' => 10,
                '20' => 20,
                '50' => 50,
                '100' => 100,
                '200' => 200,
            ],
            'selected' => $this->filterString('resultsPerPage') ?? '20',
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
