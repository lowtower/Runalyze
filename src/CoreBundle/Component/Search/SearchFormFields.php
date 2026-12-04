<?php

namespace Runalyze\Bundle\CoreBundle\Component\Search;

use DB;
use Runalyze\Activity\Duration;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Data\Weather\Condition;
use Runalyze\Data\Weather\Humidity;
use Runalyze\Data\Weather\Pressure;
use Runalyze\Data\Weather\WindSpeed;
use Runalyze\Dataset\Keys;

/**
 * Builds the field definitions for the activity search form as a plain array
 * to be consumed by templates/my/search.html.twig, replacing the legacy
 * SearchFormular. Must only be used after the legacy environment has been
 * bootstrapped (i.e. after constructing a Frontend instance).
 */
class SearchFormFields
{
    /**
     * @param array<string, mixed> $filters
     */
    public function __construct(
        private readonly RunalyzeConfigurationList $configuration,
        private readonly int $accountId,
        private readonly array $filters
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function fields(): array
    {
        return [$this->sportField(), $this->timeRangeField(), $this->sortField(), $this->chosenField('typeid', 'type', 'name', __('Type'), __('Choose activity type(s)')), $this->weatherField(), $this->chosenField('equipmentid', 'equipment', 'name', __('Equipment'), __('Choose equipment')), $this->chosenField('tagid', 'tag', 'tag', __('Tag'), __('Choose tag')), $this->notesField(), $this->numericConditionField('distance', __('Distance'), $this->configuration->getGeneral()->getDistanceUnitSystem()->distanceUnit()), $this->numericConditionField('elevation', __('Elevation'), $this->configuration->getGeneral()->getDistanceUnitSystem()->elevationUnit()), $this->stringConditionField('route', __('Route')), $this->durationConditionField('s', __('Duration')), $this->numericConditionField('gradient', __('Gradient'), '%'), $this->stringConditionField('title', __('Title')), $this->numericConditionField('pace', __('Pace'), '/km'), $this->numericConditionField('cadence', __('Cadence'), 'spm'), $this->stringConditionField('partner', __('Partner')), $this->numericConditionField('pulse_avg', __('avg. HR'), 'bpm'), $this->numericConditionField('stride_length', __('Stride length'), $this->configuration->getGeneral()->getDistanceUnitSystem()->strideLengthUnit()), $this->booleanField('is_public', __('Is public')), $this->numericConditionField('pulse_max', __('max. HR'), 'bpm'), $this->numericConditionField('power', __('Power'), 'W'), $this->booleanField('is_race', __('Is race')), $this->numericConditionField('pulse_avg_active', __('avg. HR') . ' active', 'bpm'), $this->numericConditionField(
            $this->configuration->getVO2max()->useCorrectionForElevation() ? 'vo2max_with_elevation' : 'vo2max',
            'VO2max'
        ), $this->numericConditionField('vertical_oscillation', __('Vertical oscillation'), 'cm'), $this->booleanField('use_vo2max', __('Uses VO2max')), $this->numericConditionField('trimp', __('TRIMP')), $this->numericConditionField('vertical_ratio', __('Vertical ratio'), '%'), $this->booleanField('is_track', __('Track')), $this->numericConditionField('rpe', __('RPE')), $this->numericConditionField('groundcontact', __('Ground contact'), 'ms'), $this->numericConditionField('temperature', __('Temperature'), $this->configuration->getGeneral()->getTemperatureUnit()->unit()), $this->numericConditionField('kcal', __('Energy'), $this->configuration->getGeneral()->getEnergyUnit()->unit()), $this->numericConditionField('groundcontact_balance', __('Ground Contact Balance'), 'L%'), $this->numericConditionField('wind_speed', __('Wind Speed'), new WindSpeed()->unit()), $this->numericConditionField('fit_performance_condition', __('Performance condition')), $this->numericConditionField('fit_training_effect', __('(Aerob) Training Effect')), $this->numericConditionField('humidity', __('Humidity'), new Humidity()->unit()), $this->numericConditionField('fit_vo2max_estimate', 'VO2max (laut Datei)'), $this->numericConditionField('fit_recovery_time', Keys::get(Keys::FIT_RECOVERY_TIME)->label(), 'h'), $this->numericConditionField('pressure', __('Pressure'), new Pressure()->unit()), $this->numericConditionField('climb_score', __('Climb Score')), $this->numericConditionField('percentage_hilly', __('Percentage Hilly'), '%'), $this->numericConditionField('avg_respiration_rate', 'Respiration rate', 'brpm'), $this->multiEditorField(), $this->resultsPerPageField(), $this->submitField()];
    }

    /**
     * @return array<string, mixed>
     */
    private function sportField(): array
    {
        $options = $this->dbOptions('sport', 'name');

        return [
            'kind' => 'multiselect',
            'name' => 'sportid',
            'label' => __('Sport') . $this->shortLinksForSportField(),
            'layout' => 'w100 with33erLabel',
            'options' => $options,
            'selected' => isset($this->filters['sportid']) ? $this->filterArray('sportid') : array_map(strval(...), array_keys($options)),
            'placeholder' => __('Choose sport(s)'),
        ];
    }

    private function shortLinksForSportField(): string
    {
        $code = '<span class="link chosen-select-all" data-target="sportid">' . __('all') . '</span>';
        $code .= ' | ';
        $code .= '<span class="link chosen-select-none" data-target="sportid">' . __('none') . '</span>';

        return '<span class="right small">' . $code . '&nbsp;</span>';
    }

    /**
     * @return array<string, mixed>
     */
    private function weatherField(): array
    {
        $options = [];
        $condition = new Condition(0);

        foreach (Condition::completeList() as $id) {
            $condition->set($id);

            $options[(string) $id] = $condition->string();
        }

        return [
            'kind' => 'multiselect',
            'name' => 'weatherid',
            'label' => __('Weather'),
            'layout' => 'w50 with33erLabel',
            'options' => $options,
            'selected' => $this->filterArray('weatherid'),
            'placeholder' => __('Choose weather conditions'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function chosenField(string $name, string $table, string $key, string $label, string $placeholder): array
    {
        return [
            'kind' => 'multiselect',
            'name' => $name,
            'label' => $label,
            'layout' => 'w50 with33erLabel',
            'options' => $this->dbOptions($table, $key),
            'selected' => $this->filterArray($name),
            'placeholder' => $placeholder,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function dbOptions(string $table, string $key): array
    {
        $options = [];

        $result = DB::getInstance()->query(
            'SELECT `id`, `' . $key . '` as `value` '
            . 'FROM `' . PREFIX . $table . '` '
            . 'WHERE `accountid`=' . $this->accountId . ' '
            . 'ORDER BY `id` ASC'
        )->fetchAll();

        foreach ($result as $option) {
            $options[(string) $option['id']] = (string) $option['value'];
        }

        return $options;
    }

    /**
     * @return array<string, mixed>
     */
    private function timeRangeField(): array
    {
        return [
            'kind' => 'time_range',
            'label' => __('Time range'),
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
            'label' => __('Sorting'),
            'layout' => 'w50 with33erLabel',
            'byOptions' => $this->sortByOptions(),
            'bySelected' => $this->filterString('search-sort-by'),
            'orderOptions' => [
                'DESC' => __('descending'),
                'ASC' => __('ascending'),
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

        foreach ($this->sortByOptionIds() as $keyIdOrArray) {
            if (is_array($keyIdOrArray)) {
                $options[$keyIdOrArray[0]] = $keyIdOrArray[1];
            } else {
                $key = Keys::get($keyIdOrArray);
                $column = $key->column();

                if (! is_array($column)) {
                    $options[$column] = $key->label();
                }
            }
        }

        return $options;
    }

    /**
     * @return list<array{0: string, 1: string}|int>
     */
    private function sortByOptionIds(): array
    {
        return [
            ['time', __('Date')],
            Keys::DISTANCE,
            Keys::DURATION,
            ['pace', __('Pace')],
            Keys::ELAPSED_TIME,
            Keys::ELEVATION,
            ['gradient', __('Gradient')],
            Keys::CLIMB_SCORE,
            Keys::PERCENTAGE_HILLY,
            Keys::HEARTRATE_AVG,
            Keys::HEARTRATE_MAX,
            Keys::TRIMP,
            Keys::RPE,
            Keys::ENERGY,
            Keys::VO2MAX_VALUE,
            Keys::POWER,
            Keys::CADENCE,
            Keys::STRIDE_LENGTH,
            Keys::GROUNDCONTACT,
            Keys::GROUNDCONTACT_BALANCE,
            Keys::VERTICAL_OSCILLATION,
            Keys::VERTICAL_RATIO,
            ['flight_time', __('Flight time')],
            ['flight_ratio', __('Flight ratio')],
            ['avg_impact_gs_left', __('Impact Gs') . ' (' . __('left') . ')'],
            ['avg_impact_gs_right', __('Impact Gs') . ' (' . __('right') . ')'],
            ['avg_braking_gs_left', __('Braking Gs') . ' (' . __('left') . ')'],
            ['avg_braking_gs_right', __('Braking Gs') . ' (' . __('right') . ')'],
            ['avg_footstrike_type_left', __('Footstrike type') . ' (' . __('left') . ')'],
            ['avg_footstrike_type_right', __('Footstrike type') . ' (' . __('right') . ')'],
            ['avg_pronation_excursion_left', __('Pronation excursion') . ' (' . __('left') . ')'],
            ['avg_pronation_excursion_right', __('Pronation excursion') . ' (' . __('right') . ')'],
            Keys::TOTAL_STROKES,
            Keys::SWOLF,
            Keys::FIT_VO2MAX_ESTIMATE,
            Keys::FIT_RECOVERY_TIME,
            Keys::FIT_HRV_ANALYSIS,
            Keys::FIT_TRAINING_EFFECT,
            Keys::FIT_PERFORMANCE_CONDITION_START,
            Keys::FIT_PERFORMANCE_CONDITION_END,
            Keys::TEMPERATURE,
            ['wind_speed', __('Wind speed')],
            ['wind_deg', __('Wind direction')],
            Keys::HUMIDITY,
            Keys::AIR_PRESSURE,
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
            'label' => __('Notes'),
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
                '1' => __('Yes'),
                '0' => __('No'),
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
            'label' => '<span class="atRight" rel="tooltip" title="'
                . sprintf(__('Our multi editor is limited to a maximum of %d activities.'), SearchResults::MAX_LIMIT_FOR_MULTI_EDITOR)
                . '">' . __('Send to multi editor') . '</span>',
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
            'label' => __('Results per page'),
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
            'value' => __('Search'),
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
