<?php

namespace App\Services\Import\Parser;

use App\Component\Activity\Laps\LapIntensity;
use App\Component\Activity\Pause\Pause;
use App\Component\Activity\Round\Round;
use App\Component\Activity\StrokeType;
use App\Component\Activity\Value\SelfEvaluationFeeling;
use App\Component\Math\NumericStringConverter;
use App\Component\Sport\InternalSport;
use App\Services\Import\Data\Metadata;
use App\Services\Import\Exception\ParserException;
use RuntimeException;

final class FitActivity extends AbstractSingleParser
{
    use StrtotimeWithLocalTimezoneOffsetTrait;

    /**
     * @var int [s]
     */
    public const int TIME_LIMIT_FOR_TIME_JUMP = 3600;

    private const int LOCAL_DEVICE_TYPE_BAROMETER = 4;

    public const string APP_ID_RUNSCRIBE_LIGHT = '80,32,146,179,176,221,69,173,137,179,71,42,178,6,10,182';

    public const string APP_ID_RUNSCRIBE_PLUS = '193,245,200,10,90,5,78,138,151,179,253,163,78,149,112,53';

    /**
     * @var array<string, string>
     */
    private array $Header = [];

    /**
     * @var array<string, array<int, float|int|string>>
     */
    private array $Values = [];

    private int $PauseInSeconds = 0;

    private int $TimeJumpsInSeconds = 0;

    private bool $IsSwimming = false;

    private bool $IsPaused = false;

    private bool $WasPaused = false;

    private ?int $LastStopTimestamp = null;

    /**
     * @var float [s]
     */
    private float $CompressedTotalTime = 0.0;

    /**
     * @var float [16m]
     */
    private float $CompressedTotalDistance16 = 0.0;

    /**
     * @var float [16m]
     */
    private float $CompressedLastDistance16 = 0.0;

    private string $SoftwareVersion = '';

    /**
     * @var bool|null null if the file does not list the built-in sensors
     */
    private ?bool $HasBarometer = null;

    private bool $HasEnhancedAltitude = false;

    /**
     * @var int|null Recovery time from undocumented message 140
     */
    private ?int $RecoveryTimeFallback = null;

    /**
     * @var float|null VO2max after the activity from undocumented message 140
     */
    private ?float $VO2maxAfterActivity = null;

    /**
     * @var array<string, array{string, float|int}>
     */
    private array $DeveloperFieldMappingForRecord = [
        'Power' => ['power', 1],
        'ContactTime' => ['stance_time', 10],
        'RP_Power' => ['power', 1],
        'RS_Power_AVG' => ['power', 1],
        '0_0_Power' => ['power', 1],
        'RS_ContactTime_L' => ['stance_time_left', 10],
        'RS_ContactTime_R' => ['stance_time_right', 10],
        'RS_Impact_GS_L' => ['impact_gs_left', 1],
        'RS_Impact_GS_R' => ['impact_gs_right', 1],
        'RS_Braking_GS_L' => ['braking_gs_left', 1],
        'RS_Braking_GS_R' => ['braking_gs_right', 1],
        'RS_FootStrike_L' => ['fs_type_left', 1],
        'RS_FootStrike_R' => ['fs_type_right', 1],
        'RS_Pronation_L' => ['pronation_left', 1],
        'RS_Pronation_R' => ['pronation_right', 1],
        'saturated_hemoglobin_percent' => ['smo2_0', 0.1],
        'total_hemoglobin_conc' => ['thb_0', 1],
    ];

    /**
     * @var array<int, array<string|array<int|string, float|string|int|array<string, int|float>>>>
     */
    private array $NativeFieldMappingForRecord = [
        // TODO: native fields of all used arrays
        3 => ['heart_rate'],
        4 => [
            'cadence', [
                'default' => 1,
                'SPM' => 0.5,
            ]],
        5 => [
            'distance', [
                'default' => 1,
                'm' => 100,
            ]],
        7 => ['power'],
        39 => [
            'vertical_oscillation', [
                'default' => 1,
                'Centimeters' => 100,
            ]],
        40 => [
            'stance_time', [
                'default' => 1,
                'Milliseconds' => 10,
            ]],
        54 => [['thb_0', 'thb_1'], [
            'default' => 100,
            'base_type' => [
                'uint16' => 1,
            ],
        ]],
        57 => [['smo2_0', 'smo2_1'], [
            'default' => 1,
            'base_type' => [
                'uint16' => 0.1,
            ],
        ]],
    ];

    /**
     * @var array<string, array{string, float|int}>
     */
    private array $DeveloperFieldMappingForSession = [];

    /**
     * @var array<int, array<string|array<string, int>>>
     */
    private array $NativeFieldMappingForSession = [
        9 => [
            'total_distance', [
                'default' => 1,
                'm' => 100,
            ]],
        11 => ['total_calories'],
        44 => [
            'pool_length', [
                'default' => 1,
                'm' => 100,
            ]],
    ];

    /**
     * @var array<string, array{string, float|int}>
     */
    private array $DeveloperFieldMappingForLap = [];

    /**
     * @var array<int, array<string|array<string, int>>>
     */
    private array $NativeFieldMappingForLap = [
        9 => [
            'total_distance', [
                'default' => 1,
                'm' => 100,
            ]],
    ];

    /**
     * @var array<int, string> [developer_data_index => application_id]
     */
    private array $DeveloperDataAppIds = [];

    // #TSC: time of a "record" row
    /**
     * @var int[]|null[]
     */
    private array $RecordTime = [];

    // #TSC: temporary heartrate for swimming. array-index is the lane
    /**
     * @var float[]|null[]
     */
    private array $SwimHeartrate = [];

    /**
     * @var float[]|null[]
     */
    private array $SwimTemperature = [];

    // temperatur of the battery block (only as fallback)
    /**
     * @var int[]
     */
    private array $batteryTemperature = [];

    // additional infos for strength-training
    private FitSplitsAdditionals $fitSplitsAdditionals;

    private FitWorkoutStep $fitWorkoutStep;

    public function __construct()
    {
        parent::__construct();
        $this->fitSplitsAdditionals = new FitSplitsAdditionals();
        $this->fitWorkoutStep = new FitWorkoutStep();
    }

    public function parse(): never
    {
        throw new RuntimeException('FitActivity does not support parse().');
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1886
     */
    public function finishParsing(): void
    {
        if ($this->Container->Metadata->getCreator() === 'suunto') {
            $this->Container->ActivityData->Duration = array_last($this->Container->ContinuousData->Time);
            $this->Container->Rounds->add(new Round(
                end($this->Container->ContinuousData->Distance) - $this->Container->Rounds->getTotalDistance(),
                $this->Container->ActivityData->Duration - $this->Container->Rounds->getTotalDuration()
            ));
        }

        if ($this->Container->FitDetails->RecoveryTime === null && $this->RecoveryTimeFallback !== null) {
            $this->Container->FitDetails->RecoveryTime = $this->RecoveryTimeFallback;
        }

        if ($this->VO2maxAfterActivity !== null) {
            $this->Container->FitDetails->VO2maxEstimate = $this->VO2maxAfterActivity;
        }

        if (array_any($this->Container->ContinuousData->Altitude, static fn (float|int|null $altitude): bool => $altitude !== null)) {
            $this->Container->ContinuousData->IsAltitudeDataBarometric = $this->HasBarometer ?? $this->HasEnhancedAltitude;
        }

        // #TSC: set the temporary collected/calculated values of swimming if we have "valid" values collected
        if ($this->IsSwimming) {
            if (array_sum($this->SwimHeartrate) > 0) {
                $this->Container->ContinuousData->HeartRate = $this->SwimHeartrate;
            } else {
                $this->Container->ContinuousData->HeartRate = [];
            }

            if (array_sum($this->SwimTemperature) > 0) {
                $this->Container->ContinuousData->Temperature = $this->SwimTemperature;
            } else {
                $this->Container->ContinuousData->Temperature = [];
            }
        }

        // #TSC: set the
        if ($this->Container->ActivityData->AvgTemperature === null && $this->batteryTemperature !== []) {
            $this->Container->ActivityData->AvgTemperature = (int) round(array_sum($this->batteryTemperature) / count($this->batteryTemperature));
        }

        // #TSC: Save additional infos of splits (f.e. strong-training) as JSON
        if ($this->fitSplitsAdditionals->hasData()) {
            $this->Container->ActivityData->SplitsAdditional = $this->fitSplitsAdditionals->getFinishedSplitsAdditional();
        }

        // #TSC: if the training has a "goal", mark it
        if ($this->fitWorkoutStep->hasCustomTarget() || $this->Container->ActivityData->PaceGoal) {
            $this->Container->ActivityData->WithGoal = true;
        }
    }

    public function readSensorsForMultiSessionFrom(self $previousSession): void
    {
        $this->HasBarometer = $previousSession->HasBarometer;
    }

    public function readMetadataForMultiSessionFrom(Metadata $metadata): void
    {
        $this->Container->Metadata->setCreator($metadata->getCreator(), $metadata->getCreatorDetails());
        $this->Container->Metadata->setTimestamp(PHP_INT_MAX, $metadata->getTimezoneOffset());
    }

    private function readDeveloperDataId(): void
    {
        if ($this->Values['application_id']) {
            $this->DeveloperDataAppIds[$this->integer('developer_data_index')] = $this->text('application_id');
        }
    }

    private function readFieldDescription(): void
    {
        switch ($this->Values['native_mesg_num'][1] ?? null) {
            case 'record':
                $this->readFieldDescriptionFor($this->NativeFieldMappingForRecord, $this->DeveloperFieldMappingForRecord);
                break;

            case 'session':
                $this->readFieldDescriptionFor($this->NativeFieldMappingForSession, $this->DeveloperFieldMappingForSession);
                break;

            case 'lap':
                $this->readFieldDescriptionFor($this->NativeFieldMappingForLap, $this->DeveloperFieldMappingForLap);
                break;
        }
    }

    /**
     * @param array<array-key, mixed[]> $nativeFieldMapping
     * @param array<string, array{string, float|int}> $fieldMapping
     */
    private function readFieldDescriptionFor(array &$nativeFieldMapping, array &$fieldMapping): void
    {
        if (isset($this->Values['developer_data_index']) && isset($this->DeveloperDataAppIds[$this->integer('developer_data_index')])) {
            $this->adjustFieldDescriptionForDeveloperApp($this->DeveloperDataAppIds[$this->integer('developer_data_index')]);
        }

        if (! isset($this->Values['developer_data_index']) || ! isset($this->Values['field_name']) || ! isset($this->Values['field_definition_number'])) {
            return;
        }

        $devFieldName = str_replace(['"', ' '], ['', '_'], $this->text('field_name', 0));
        $fieldName = $this->Values['developer_data_index'][0] . '_' . $this->Values['field_definition_number'][0] . '_' . $devFieldName;
        $fieldName = $this->normalizeFieldName($fieldName);

        if (
            isset($this->Values['native_field_num'])
            && ! empty($nativeFieldMapping[$this->text('native_field_num', 0)][0])
        ) {
            $nativeFieldNum = $this->text('native_field_num', 0);
            $unitDefinition = str_replace('"', '', $this->text('units', 0));

            $mappingKey = $nativeFieldMapping[$nativeFieldNum][0];
            $mappingFactor = $nativeFieldMapping[$nativeFieldNum][1] ?? 1;

            if (is_array($mappingFactor)) {
                if (isset($mappingFactor[$unitDefinition])) {
                    $mappingFactor = $mappingFactor[$unitDefinition];
                } elseif (isset($this->Values['fit_base_type_id']) && isset($mappingFactor['base_type'][$this->text('fit_base_type_id')])) {
                    $mappingFactor = $mappingFactor['base_type'][$this->text('fit_base_type_id')];
                } else {
                    $mappingFactor = $mappingFactor['default'];
                }
            }

            if (is_array($mappingKey)) {
                if ($mappingKey === []) {
                    return;
                }

                $mappingKey = array_shift($nativeFieldMapping[$nativeFieldNum][0]);
            }

            $fieldMapping[$fieldName] = [(string) $mappingKey, (float) $mappingFactor];
        } elseif (isset($fieldMapping[$devFieldName])) {
            $fieldMapping[$fieldName] = $fieldMapping[$devFieldName];
        }
    }

    private function normalizeFieldName(string $fieldName): string
    {
        $normalized = '';

        foreach (str_split((string) preg_replace('/\s+/', '_', $fieldName)) as $char) {
            $normalized .= preg_match('/\W/', $char) === 1 ? sprintf('_%02x_', ord($char[0])) : $char;
        }

        return $normalized;
    }

    private function adjustFieldDescriptionForDeveloperApp(string $appId): void
    {
        if ($appId === self::APP_ID_RUNSCRIBE_LIGHT || $appId === self::APP_ID_RUNSCRIBE_PLUS) {
            $this->adjustFieldDescriptionForRunScribeLight();
        }
    }

    /**
     * @see https://github.com/ScribeLabs/garmin-connect-iq-runscribe-light/blob/master/resources/resources.xml
     */
    private function adjustFieldDescriptionForRunScribeLight(): void
    {
        $fieldName = $this->Values['developer_data_index'][0] . '_' . $this->Values['field_definition_number'][0] . '_';
        $resultingFieldNames = [
            0 => 'impact_gs_left',
            1 => 'braking_gs_left',
            2 => 'fs_type_left',
            3 => 'pronation_left',
            6 => 'impact_gs_right',
            7 => 'braking_gs_right',
            8 => 'fs_type_right',
            9 => 'pronation_right',
            12 => 'power',
        ];

        if (isset($resultingFieldNames[$this->integer('field_definition_number')])) {
            $this->DeveloperFieldMappingForRecord[$fieldName] = [
                $resultingFieldNames[$this->integer('field_definition_number')],
                1.0,
            ];
        }
    }

    public function parseLine(string $line): void
    {
        if ($line[0] == '=') {
            if ($this->Header === []) {
                $this->setHeaderFrom($line);
            } else {
                $this->interpretCurrentValues();

                $this->Header = [];
                $this->Values = [];
            }
        } elseif ($line[0] == '-') {
            $this->addValueFrom($line);
        }
    }

    private function setHeaderFrom(string $line): void
    {
        foreach (explode(' ', substr($line, 2)) as $info) {
            $info = explode('=', $info);
            $this->Header[$info[0]] = $info[1];
        }
    }

    private function addValueFrom(string $line): void
    {
        $line = substr($line, 4);
        $values = explode('=', $line);

        if (count($values) > 2 && str_starts_with($values[1], '"')) {
            // Strings only have one value, but can contain equals signs.
            $this->Values[$values[0]] = [implode('=', array_slice($values, 1))];
        } elseif (count($values) === 3) {
            $this->Values[$values[0]] = [$values[1], $values[2]];
        } elseif (count($values) >= 2) {
            $this->Values[$values[0]] = [$values[1]];
        }
    }

    /**
     * @param int $index 0 for the raw value, 1 for the value interpreted by the converter
     */
    private function text(string $field, int $index = 1): string
    {
        return (string) $this->Values[$field][$index];
    }

    /**
     * @param int $index 0 for the raw value, 1 for the value interpreted by the converter
     */
    private function number(string $field, int $index = 0): float
    {
        return (float) $this->Values[$field][$index];
    }

    /**
     * @param int $index 0 for the raw value, 1 for the value interpreted by the converter
     */
    private function integer(string $field, int $index = 0): int
    {
        return (int) $this->Values[$field][$index];
    }

    private function interpretCurrentValues(): void
    {
        if (isset($this->Header['NAME'])) {
            switch ($this->Header['NAME']) {
                case 'file_id':
                    $this->readFileId();
                    break;

                case 'file_creator':
                case 'activity':
                    break;

                case 'device_info':
                    $this->readDeviceInfo();
                    break;

                case 'sport':
                    $this->readSport();
                    break;

                case 'event':
                    $this->readEvent();
                    break;

                case 'record':
                    $this->readRecord();
                    break;

                case 'hrv':
                    $this->readHRV();
                    break;

                case 'lap':
                    $this->readLap();
                    break;

                case 'session':
                    $this->readSession();
                    break;

                case 'length':
                    $this->readLength();
                    break;

                case 'developer_data_id':
                    $this->readDeveloperDataId();
                    break;

                case 'field_description':
                    $this->readFieldDescription();
                    break;

                case 'battery':
                    $this->readBattery(); // #TSC
                    break;

                case 'user_profile':
                    $this->readUserProfile();
                    break;

                case 'set': // #TSC a "set" of Krafttraining are interpreded as laps
                    $this->readSet();
                    break;

                case 'workout': // #TSC
                    $this->readWorkout();
                    break;

                case 'workout_step': // #TSC
                    $this->fitWorkoutStep->collectWorkoutstep($this->Values);
                    break;

                case 'split': // #TSC
                    $this->readSplit();
                    break;

                case 'time_in_zone': // #TSC
                    $this->readTimeInZone();
                    break;
            }
        } elseif (isset($this->Header['NUMBER'])) {
            switch ($this->Header['NUMBER']) {
                case 79:
                    $this->readUndocumentedUserData();
                    break;

                case 140:
                    $this->readUndocumentedDataBlob140();
                    break;
            }
        }
    }

    private function readFileId(): void
    {
        if (isset($this->Values['type']) && $this->Values['type'][1] != 'activity') {
            throw new ParserException('FIT file is not specified as activity.');
        }

        if (isset($this->Values['time_created'])) {
            $this->Container->Metadata->setTimestampAndTimezoneOffsetWithUtcFixFrom($this->text('time_created'));
        }

        if (isset($this->Values['manufacturer'])) {
            $this->Container->Metadata->setCreator($this->text('manufacturer'));
        }
    }

    private function readDeviceInfo(): void
    {
        $this->readBarometer();

        if (isset($this->Values['device_index']) && $this->Values['device_index'][0] == 0) {
            if (isset($this->Values['garmin_product'])) {
                $this->Container->Metadata->setCreator($this->text('garmin_product'));
            }

            if (isset($this->Values['software_version'])) {
                $this->SoftwareVersion = $this->text('software_version');

                $this->Container->Metadata->setCreator($this->Container->Metadata->getCreator(), 'firmware ' . $this->SoftwareVersion);
            }
        }
    }

    private function readBarometer(): void
    {
        if (isset($this->Values['device_type'], $this->Values['source_type']) && $this->text('source_type') === 'local') {
            $this->HasBarometer = $this->HasBarometer === true || $this->integer('device_type') === self::LOCAL_DEVICE_TYPE_BAROMETER;
        }
    }

    private function readAltitude(): float|int|null
    {
        foreach (['enhanced_altitude', 'altitude'] as $field) {
            if (isset($this->Values[$field]) && $this->number($field) !== 0.0) {
                $this->HasEnhancedAltitude = $this->HasEnhancedAltitude || $field === 'enhanced_altitude';

                return AltitudeConverter::toMeters(rtrim($this->text($field), ' m'));
            }
        }

        return null;
    }

    private function readSession(): void
    {
        $this->mapDeveloperFieldsToNativeFieldsFor($this->DeveloperFieldMappingForSession);
        $this->readTitleFromDeveloperFields();

        // #TSC swiming or STRENGTH_TRAINING have a "special" belastungs-time
        if (($this->IsSwimming
                || $this->Container->Metadata->getInternalSport() === InternalSport::StrengthTraining
                || $this->Container->Metadata->getInternalSport() === InternalSport::HiitCardio)
                && isset($this->Values['total_active_time'])) {
            // #TSC: if special activity and "total_active_time" is available, this is the real swim time without rests (this was introduced with a new FW-version)
            $this->Container->ActivityData->Duration += round($this->number('total_active_time') / 1e3);
        } else {
            // if no "new" total_active_time or "no swimming" use the "default" time
            if (isset($this->Values['total_timer_time'])) {
                $this->Container->ActivityData->Duration += round($this->number('total_timer_time') / 1e3);
            }
        }

        if (isset($this->Values['total_elapsed_time'])) {
            $this->Container->ActivityData->ElapsedTime += round($this->number('total_elapsed_time') / 1e3);
        }

        if (isset($this->Values['total_distance'])) {
            $this->Container->ActivityData->Distance += round($this->number('total_distance') / 1e5, 3);
        }

        if (isset($this->Values['total_calories'])) {
            $this->Container->ActivityData->EnergyConsumption += $this->integer('total_calories');
        }

        // #TSC calories in rest
        if (isset($this->Values['total_calories_rest'])) {
            $this->Container->ActivityData->EnergyInRest += $this->integer('total_calories_rest');
        }

        if (isset($this->Values['total_strokes'])) {
            $this->Container->ActivityData->TotalStrokes = $this->integer('total_strokes');
        }

        if (isset($this->Values['avg_swimming_cadence'])) {
            $this->Container->ActivityData->AvgCadence = NumericStringConverter::toNumber($this->text('avg_swimming_cadence', 0));
        }

        if (isset($this->Values['pool_length'])) {
            $this->Container->ActivityData->PoolLength = $this->integer('pool_length');
        }

        // #TSC add respiration rate AVG + MAX
        if (isset($this->Values['avg_respiration_rate'])) {
            $this->Container->ActivityData->AvgRespirationRate = (int) round($this->number('avg_respiration_rate') / 100, 0);
        }

        if (isset($this->Values['max_respiration_rate'])) {
            $this->Container->ActivityData->MaxRespirationRate = (int) round($this->number('max_respiration_rate') / 100, 0);
        }

        if (isset($this->Values['sport'])) {
            // #TSC in the session (same as NAME=sport) the sport is also stored
            // not sure whats the best way and what to use in which case (and when they can differ); but use both as implementation before
            $this->readSportProfile();
        }

        // #TSC: save effect (import at least is greater 0 - see also src/Services/Import/Filter/OutOfRangeValueFilter.php)
        if (isset($this->Values['training_effect_benefit']) && $this->Values['training_effect_benefit'][0] > 0 && $this->Values['training_effect_benefit'][0] <= 99) {
            $this->Container->FitDetails->TrainingEffectBenefit = $this->integer('training_effect_benefit');
        }

        // #TSC: save effect (import at least is greater 0 - see also src/Services/Import/Filter/OutOfRangeValueFilter.php)
        if (isset($this->Values['total_training_effect']) && $this->Values['total_training_effect'][0] > 0 && $this->Values['total_training_effect'][0] <= 99.0) {
            $this->Container->FitDetails->TrainingEffect = $this->number('total_training_effect') / 10;
        }

        // #TSC: save anaerob effect (import at least is greater 0 - see also src/Services/Import/Filter/OutOfRangeValueFilter.php)
        if (isset($this->Values['total_anaerobic_training_effect']) && $this->Values['total_anaerobic_training_effect'][0] > 0 && $this->Values['total_anaerobic_training_effect'][0] <= 99.0) {
            $this->Container->FitDetails->AnaerobicTrainingEffect = $this->number('total_anaerobic_training_effect') / 10;
        }

        // #TSC: fit ascent / descent
        if (isset($this->Values['total_ascent']) && $this->Values['total_ascent'][0] != 0) {
            $this->Container->FitDetails->TotalAscent = $this->integer('total_ascent');
        }

        if (isset($this->Values['total_descent']) && $this->Values['total_descent'][0] != 0) {
            $this->Container->FitDetails->TotalDescent = $this->integer('total_descent');
        }

        // #TSC: fit self evaluation
        if (isset($this->Values['self_evaluation_felt'])) {
            $this->Container->FitDetails->SelfEvaluationFeeling = SelfEvaluationFeeling::tryFromFit($this->integer('self_evaluation_felt'))?->value;
        }

        if (isset($this->Values['self_evaluation_perceived_effort'])) {
            $this->Container->FitDetails->SelfEvaluationPerceivedEffort = (int) ($this->number('self_evaluation_perceived_effort') / 10);
        }

        // #TSC: set avg temperature
        if (isset($this->Values['avg_temperature'])) {
            $this->Container->ActivityData->AvgTemperature = $this->integer('avg_temperature');
        }

        // #TSC: total cycles (for strength training)
        if (isset($this->Values['total_cycles']) && $this->Values['total_cycles'][0] > 0) {
            $this->Container->ActivityData->TotalCycles = $this->integer('total_cycles');
        }

        // #TSC: training load peak
        if (isset($this->Values['xxx168']) && $this->Values['xxx168'][0] > 0) {
            $this->Container->FitDetails->LoadPeak = (int) round($this->number('xxx168') / 65536, 0);
        }

        // #TSC: sweat loss (Schweisverlust)
        if (isset($this->Values['sweat_loss']) && $this->Values['sweat_loss'][0] != 0) {
            $this->Container->FitDetails->SweatLoss = $this->integer('sweat_loss');
        }
    }

    /**
     * The FIT profile has no field for the title of an activity, but some apps add their own one to the session.
     */
    private function readTitleFromDeveloperFields(): void
    {
        $field = array_find_key($this->Values, static fn (array $value, string $name): bool => preg_match('/^\d+_\d+_title$/i', $name) === 1);

        if ($field === null) {
            return;
        }

        $title = trim($this->withoutQuotes($this->text($field, 0)));

        if ($title !== '') {
            $this->Container->Metadata->setDescription($title);
        }
    }

    private function withoutQuotes(string $text): string
    {
        return (string) preg_replace('/^"(.*)"$/s', '$1', $text);
    }

    private function readSport(): void
    {
        $this->readSportProfile();

        // #TSC: set original sport-name to notes
        if (isset($this->Values['name'])) {
            $v = 'Profile: ' . substr($this->text('name', 0), 1, -1);
            if (! empty($this->Container->Metadata->getNotes())) {
                $v = $v . "\n" . $this->Container->Metadata->getNotes();
            }

            $this->Container->Metadata->setNotes($v);
        }
    }

    /**
     * #TSC
     * Reads the sports-type (running, climbing...) from the FIT data and sets the internal sport ID
     * and sport name.
     */
    private function readSportProfile(): void
    {
        $metadata = $this->Container->Metadata;

        // Do not overwrite a sport that has already been identified.
        if ($metadata->getInternalSport() instanceof InternalSport && $metadata->getSportName() !== ''
        ) {
            return;
        }

        // Some FIT messages contain a profile name but no sport field.
        if (! isset($this->Values['sport'][0])) {
            if (isset($this->Values['name'][0])) {
                $metadata->setSportName($this->normalizeSportName($this->text('name', 0)));
            }

            return;
        }

        $internalSport = InternalSport::fromFit(
            $this->integer('sport'),
            isset($this->Values['sub_sport'][0]) ? $this->integer('sub_sport') : 0
        );

        $fitSportName = (string) ($this->Values['sport'][1] ?? '');
        $metadata->setInternalSport($internalSport);
        $metadata->setSportName($this->getSportNameFor($internalSport, $fitSportName));
    }

    private function readUserProfile(): void
    {
        if (isset($this->Values['xxx39'])) {
            $this->Container->FitDetails->VO2maxEstimate = round($this->number('xxx39', 1) * 3.5, 2);
        }
    }

    private function readUndocumentedUserData(): void
    {
        if (isset($this->Values['unknown0']) && $this->Container->FitDetails->VO2maxEstimate == 0.0) {
            // VO2max before the activity, used if the file has no value from after the activity
            $this->Container->FitDetails->VO2maxEstimate = round($this->integer('unknown0', 1) * 3.5 / 1024, 2);
        }
    }

    private function readUndocumentedDataBlob140(): void
    {
        if (isset($this->Values['performance_condition_end'])) {
            $this->Container->FitDetails->PerformanceConditionEnd = (int) (100 + $this->number('performance_condition_end', 1));
            if ($this->Container->FitDetails->PerformanceCondition === null && $this->Container->FitDetails->HrvAnalysis !== null) {
                $this->Container->FitDetails->PerformanceCondition = $this->Container->FitDetails->HrvAnalysis;
                $this->Container->FitDetails->HrvAnalysis = null;
            }
        }

        if (isset($this->Values['unknown7']) && $this->integer('unknown7', 1) > 0) {
            $this->VO2maxAfterActivity = round($this->integer('unknown7', 1) * 3.5 / 65536, 2);
        }

        if (isset($this->Values['recovery_time'])) {
            $this->RecoveryTimeFallback = $this->integer('recovery_time', 1);
        }

        // #TSC: set Running Lactate Threshold Heart Rate, (in bpm) from 140er unknown14
        if (isset($this->Values['lactate_threshold_hr_bpm'])) {
            $lthr = $this->integer('lactate_threshold_hr_bpm', 1);
            if ($lthr > 0 && $lthr <= 250) {
                $this->Container->FitDetails->LactateThresholdHR = $lthr;
            }
        }

        // #TSC: set Running Lactate Threshold Pace, (in m/s) from 140er (should always be filled if lactate_threshold_hr_bpm is)
        if (isset($this->Values['lactate_threshold_pace'])) {
            $ltp = $this->number('lactate_threshold_pace');
            // a value of 999 means 99 km/h
            if ($ltp > 0 && $ltp <= 999) {
                // see https://forum.intervals.icu/t/all-fields-from-garmin-activity/28097
                $this->Container->FitDetails->LactateThresholdPace = round($ltp / 36, 2);
            }
        }
    }

    private function readEvent(): void
    {
        if (isset($this->Values['event']) && isset($this->Values['data'])) {
            switch ($this->integer('event', 1)) {
                case 37:
                    $this->Container->FitDetails->VO2maxEstimate = $this->integer('data', 1);
                    return;

                case 38:
                    $this->Container->FitDetails->RecoveryTime = $this->integer('data', 1);
                    return;

                case 39:
                    $creator = $this->Container->Metadata->getCreator();

                    // TODO: this may need more device and firmware specific conditions
                    if ($this->hasPerformanceCondition($creator) && is_numeric($this->Values['data'][1])) {
                        $v = $this->integer('data', 1);
                        if ($v >= 0 && $v <= 255) {
                            // must set the original value around 100, because the UI substracts 100 - see class.SectionMiscellaneousRow.php
                            // (and there is src/Services/Import/Filter/OutOfRangeValueFilter.php)
                            $this->Container->FitDetails->PerformanceCondition = $v;
                        }
                    } else {
                        $this->Container->FitDetails->HrvAnalysis = $this->integer('data', 1);
                    }

                    return;
            }
        }

        if (! isset($this->Values['event']) || $this->Values['event'][1] != 'timer' || ! isset($this->Values['event_type'])) {
            return;
        }

        $thisTimestamp = $this->strtotime($this->text('timestamp'));

        if ($this->Container->ContinuousData->Time !== [] && ($this->Values['event_type'][1] == 'stop_all' || $this->Values['event_type'][1] == 'stop')) {
            $this->IsPaused = true;
            $this->LastStopTimestamp = $thisTimestamp;
        } elseif ($this->Values['event_type'][1] == 'start') {
            if ($this->IsPaused && ($thisTimestamp - $this->Container->Metadata->getTimestamp()) < end($this->Container->ContinuousData->Time)) {
                $this->Container->PausesToApply->add(new Pause(
                    $this->LastStopTimestamp - $this->Container->Metadata->getTimestamp(),
                    $thisTimestamp - $this->LastStopTimestamp
                ));
            } elseif ($this->IsPaused) {
                $this->WasPaused = true;
            }

            $this->IsPaused = false;

            if ($this->LastStopTimestamp === null) {
                $this->Container->Metadata->setTimestampAndTimezoneOffsetWithUtcFixFrom($this->text('timestamp'));
            } elseif ($thisTimestamp > $this->LastStopTimestamp) {
                $this->PauseInSeconds += $thisTimestamp - $this->LastStopTimestamp;
            }
        }
    }

    /**
     * read data from battery block.
     * #TSC
     */
    private function readBattery(): void
    {
        // set temperature of battery; besser als gar nichts ;-) will stored every 5 minutes on a Fenix 6
        if (isset($this->Values['temperature'])) {
            $this->batteryTemperature[] = $this->integer('temperature');
        }
    }

    /**
     * TSC: list of devices which support Performance Condition
     * Mapping number to device see https://github.com/Runalyze/devices/blob/master/src/Mapping/GarminFitSdkMapping.php
     */
    private function hasPerformanceCondition(string $creator): bool
    {
        return str_starts_with($creator, 'fr630') || $creator === '2156' || $creator === '2310' || $creator === '2311'                             // GARMIN_FORERUNNER_630
            || str_starts_with($creator, 'fr645') || $creator === '2886' || $creator === '3003' || $creator === '2888' || $creator === '3004'       // GARMIN_FORERUNNER_645
            || str_starts_with($creator, 'fr935') || $creator === '2691' || $creator === '2833'                                                   // GARMIN_FORERUNNER_935
            || in_array($creator, ['3113', '3441', 'fr945', 'fr945_asia'], true)                                                               // GARMIN_FORERUNNER_945
            || str_starts_with($creator, 'fr735xt') || $creator === '2158' || $creator === '2533' || $creator === '2534' || $creator === '2158'     // GARMIN_FORERUNNER_735_X_T
                || $creator === '2533' || $creator === '2534'
            || str_starts_with($creator, 'fenix3')                                                                                              // GARMIN_FENIX 3...
            || $creator === '2050' || $creator === '2188' || $creator === '2293' || $creator === '2407' || $creator === '2408' || $creator === '2189'
            || $creator === '2375' || $creator === '2432' || $creator === '2413' || $creator === '2473' || $creator === '2474' || $creator === '2475'
            || $creator === '2476' || $creator === '2477'
            || str_starts_with($creator, 'fenix5')                                                                                              // GARMIN FENIX 5...
            || $creator === '2697' || $creator === '3110' || $creator === '2796' || $creator === '2797' || $creator === '2544' || $creator === '2604'
            || $creator === '2798' || $creator === '3089' || $creator === '3135' || $creator === '2900' || $creator === '3134' || $creator === '3111'
            || $creator === '2798' || $creator === '3089' || $creator === '3135' || $creator === '2900' || $creator === '3134' || $creator === '3111'
            || str_starts_with($creator, 'fenix6')                                                                                              // GARMIN_FENIX 6...
            || $creator === '3287' || $creator === '3288' || $creator === '3289' || $creator === '3290' || $creator === '3291' || $creator === '3512'
            || $creator === '3513' || $creator === '3514' || $creator === '3515' || $creator === '3516';
    }

    private function readRecord(): void
    {
        if (
            $this->IsPaused // Should not happen?
            || count($this->Values) === 1
            || (! isset($this->Values['compressed_speed_distance']) && ! isset($this->Values['timestamp']))
        ) {
            return;
        }

        if ($this->IsSwimming) {
            // #TSC: if swimming, also save this values (if available)
            $this->Container->ContinuousData->HeartRate[] = isset($this->Values['heart_rate']) ? $this->integer('heart_rate') : null;
            $this->Container->ContinuousData->Temperature[] = isset($this->Values['temperature']) ? $this->integer('temperature') : null;

            // save also the timestamp of the record
            $this->RecordTime[] = isset($this->Values['timestamp']) ? $this->integer('timestamp') : null;

            return;
        }

        $this->mapDeveloperFieldsToNativeFieldsFor($this->DeveloperFieldMappingForRecord);

        if (isset($this->Values['compressed_speed_distance'])) {
            $time = $this->parseCompressedSpeedDistance();
            $last = -1;
        } else {
            if ($this->Container->ContinuousData->Time === []) {
                $startTime = $this->strtotime($this->text('timestamp'));

                if ($startTime < $this->Container->Metadata->getTimestamp()) {
                    $this->Container->Metadata->setTimestampAndTimezoneOffsetWithUtcFixFrom($this->text('timestamp'));
                }
            }

            $time = $this->strtotime($this->text('timestamp')) - $this->Container->Metadata->getTimestamp() - $this->PauseInSeconds - $this->TimeJumpsInSeconds;
            $last = array_last($this->Container->ContinuousData->Time);

            if ($this->WasPaused) {
                $pause = new Pause((int) $last, $this->strtotime($this->text('timestamp')) - $this->LastStopTimestamp);
                $pause->setHeartRateDetails(
                    array_last($this->Container->ContinuousData->HeartRate),
                    isset($this->Values['heart_rate']) ? $this->integer('heart_rate') : null
                );

                $this->Container->Pauses->add($pause);
                $this->WasPaused = false;
            } elseif ($time - $last > self::TIME_LIMIT_FOR_TIME_JUMP) {
                $this->TimeJumpsInSeconds += (int) ($time - $last);

                return;
            }
        }

        if ($time < $last) {
            return;
        }

        // #TSC: save also the timestamp of the record
        $this->RecordTime[] = isset($this->Values['timestamp']) ? $this->integer('timestamp') : null;

        $this->Container->ContinuousData->Latitude[] = isset($this->Values['position_lat']) ? NumericStringConverter::toNumber(substr($this->text('position_lat'), 0, -4)) : null;
        $this->Container->ContinuousData->Longitude[] = isset($this->Values['position_long']) ? NumericStringConverter::toNumber(substr($this->text('position_long'), 0, -4)) : null;

        $this->Container->ContinuousData->Altitude[] = $this->readAltitude();
        $this->Container->ContinuousData->Distance[] = isset($this->Values['distance']) ? $this->number('distance') / 1e5 : array_last($this->Container->ContinuousData->Distance);
        $this->Container->ContinuousData->HeartRate[] = isset($this->Values['heart_rate']) ? $this->integer('heart_rate') : null;
        $this->Container->ContinuousData->Cadence[] = isset($this->Values['cadence']) ? $this->integer('cadence') : null;
        $this->Container->ContinuousData->Power[] = isset($this->Values['power']) ? $this->integer('power') : null;
        $this->Container->ContinuousData->LeftRightBalance[] = isset($this->Values['left_right_balance']) ? $this->integer('left_right_balance') : null;
        $this->Container->ContinuousData->Temperature[] = isset($this->Values['temperature']) ? $this->integer('temperature') : null;
        // #TSC added performance-condition and respiration-rate
        $this->Container->ContinuousData->PerformanceCondition[] = isset($this->Values['perf_cond']) ? $this->integer('perf_cond') : null;
        // respiration-rate is 1000er; means 3500 => 35 per minute
        $this->Container->ContinuousData->RespirationRate[] = isset($this->Values['respiration_rate']) ? round((int) ($this->number('respiration_rate') / 100), 0) : null;

        $this->Container->ContinuousData->Time[] = $time;

        // Running Dynamics
        $this->Container->ContinuousData->GroundContactTime[] = isset($this->Values['stance_time']) ? round($this->number('stance_time') / 10) : (
            isset($this->Values['stance_time_left']) && isset($this->Values['stance_time_right']) ? round(($this->number('stance_time_left') + $this->number('stance_time_right')) / 2 / 10) : null
        );
        $this->Container->ContinuousData->VerticalOscillation[] = isset($this->Values['vertical_oscillation']) ? round($this->number('vertical_oscillation') / 10) : null;
        $this->Container->ContinuousData->GroundContactBalance[] = isset($this->Values['stance_time_balance']) ? $this->integer('stance_time_balance') : (
            isset($this->Values['stance_time_left']) && isset($this->Values['stance_time_right']) ? round(10000 * $this->number('stance_time_left') / ($this->number('stance_time_left') + $this->number('stance_time_right'))) : null
        );

        // Fit developer fields
        $this->Container->ContinuousData->MuscleOxygenation[] = isset($this->Values['smo2_0']) ? $this->integer('smo2_0') : null;
        $this->Container->ContinuousData->MuscleOxygenation_2[] = isset($this->Values['smo2_1']) ? $this->integer('smo2_1') : null;
        $this->Container->ContinuousData->TotalHaemoglobin[] = isset($this->Values['thb_0']) ? $this->integer('thb_0') : null;
        $this->Container->ContinuousData->TotalHaemoglobin_2[] = isset($this->Values['thb_1']) ? $this->integer('thb_1') : null;

        // RunScribe fields
        $this->Container->ContinuousData->ImpactGsLeft[] = isset($this->Values['impact_gs_left']) ? round($this->number('impact_gs_left'), 1) : null;
        $this->Container->ContinuousData->ImpactGsRight[] = isset($this->Values['impact_gs_right']) ? round($this->number('impact_gs_right'), 1) : null;
        $this->Container->ContinuousData->BrakingGsLeft[] = isset($this->Values['braking_gs_left']) ? round($this->number('braking_gs_left'), 1) : null;
        $this->Container->ContinuousData->BrakingGsRight[] = isset($this->Values['braking_gs_right']) ? round($this->number('braking_gs_right'), 1) : null;
        $this->Container->ContinuousData->FootstrikeTypeLeft[] = isset($this->Values['fs_type_left']) ? $this->integer('fs_type_left') : null;
        $this->Container->ContinuousData->FootstrikeTypeRight[] = isset($this->Values['fs_type_right']) ? $this->integer('fs_type_right') : null;
        $this->Container->ContinuousData->PronationExcursionLeft[] = isset($this->Values['pronation_left']) ? round($this->number('pronation_left'), 1) : null;
        $this->Container->ContinuousData->PronationExcursionRight[] = isset($this->Values['pronation_right']) ? round($this->number('pronation_right'), 1) : null;

        if ($time === $last) {
            $this->mergeRecord();
        }
    }

    /**
     * @param array<string, array{string, float|int}> $developerFieldMapping
     */
    private function mapDeveloperFieldsToNativeFieldsFor(array $developerFieldMapping): void
    {
        foreach ($developerFieldMapping as $devFieldName => $nativeData) {
            $nativeFieldName = $nativeData[0];
            $nativeFactor = $nativeData[1];

            if (isset($this->Values[$devFieldName]) && ((int) $this->Values[$devFieldName][0] !== 0 || ! isset($this->Values[$nativeFieldName]))) {
                $this->Values[$devFieldName][0] = (float) $this->Values[$devFieldName][0] * $nativeFactor;
                $this->Values[$nativeFieldName] = $this->Values[$devFieldName];
            }
        }
    }

    private function mergeRecord(): void
    {
        $i = array_key_last($this->Container->ContinuousData->Time);

        foreach ($this->Container->ContinuousData->getPropertyNamesOfArrays() as $key) {
            if (array_key_exists((string) $i, $this->Container->ContinuousData->{$key})) {
                $last = $this->Container->ContinuousData->{$key}[$i - 1];
                $current = array_pop($this->Container->ContinuousData->{$key});

                if ($current != 0 && $last == 0) {
                    $this->Container->ContinuousData->{$key}[$i - 1] = $current;
                }
            }
        }
    }

    /**
     * @see FIT SDK, e.g. at https://github.com/dgaff/fitsdk/blob/7f38d911388b7cdc3db7bf0318239352928faa8b/c/examples/decode/decode.c#L132-L146
     * @return float current time
     */
    private function parseCompressedSpeedDistance(): float
    {
        if (! isset($this->Values['compressed_speed_distance'])) {
            throw new RuntimeException('compressed_speed_distance is not set.');
        }

        $values = array_map(intval(...), explode(',', $this->text('compressed_speed_distance')));

        if (count($values) === 3) {
            $speed100 = $values[0] | (($values[1] & 0x0F) << 8);

            $distance16 = ($values[1] >> 4) | ($values[2] << 4);
            $distance16diff = ($distance16 - $this->CompressedLastDistance16) & 0x0FFF;
            $this->CompressedTotalDistance16 += $distance16diff;
            $this->CompressedLastDistance16 = $distance16;

            $this->CompressedTotalTime += ($distance16diff / 16.0) / ($speed100 / 100.0);
            $this->Values['distance'][0] = 100 * $this->CompressedTotalDistance16 / 16.0;
        }

        return round($this->CompressedTotalTime);
    }

    private function readLap(): void
    {
        $this->mapDeveloperFieldsToNativeFieldsFor($this->DeveloperFieldMappingForLap);

        if (isset($this->Values['total_timer_time']) && isset($this->Values['total_distance']) && round($this->number('total_timer_time') / 1e3) > 0) {
            $r = new Round(
                $this->number('total_distance') / 1e5,
                $this->number('total_timer_time') / 1e3,
                $this->isActiveLap() // #TSC is swimming and no real activity in this lap ==> pause/rest
            );

            // if there is a Garmin training with workout(_steps) some more details can be set/stored
            $splitAdds = null;
            if (isset($this->Values['wkt_step_index'])) {
                $i = $this->integer('wkt_step_index');

                // #TSC set more detailed intensity (like warmup or recovery) for this lap
                $v = $this->fitWorkoutStep->getIntensity($i);
                if ($v instanceof LapIntensity) {
                    // special case: if we have a lap with time and distance and its marked as REST we change it to RECOVERY
                    // if i use Fenix6 with interval created on the device, the laps between the intervals are pause - but i want RECOVERY
                    if ($v === LapIntensity::Rest) {
                        $v = LapIntensity::Recovery;
                    }

                    $r->setIntensity($v);
                }

                // #TSC set custom target from workout_step (like pace or HR)
                $splitAdds = $this->fitWorkoutStep->getSplitAdditionals($i);
            }

            $this->Container->Rounds->add($r);

            // #TSC additional infos for this lap
            $this->fitSplitsAdditionals->collectLap($this->Values, $this->isActiveLap(), $this->IsSwimming, $splitAdds);
        }
    }

    /**
     * #TSC read the sets of a strength-training as "normal" laps
     */
    private function readSet(): void
    {
        $round = $this->fitSplitsAdditionals->getSetRoundAndCollect($this->Values);
        if ($round instanceof Round) {
            $this->Container->Rounds->add($round);
        }
    }

    // "NAME=length" is a swim lane
    private function readLength(): void
    {
        if (! $this->IsSwimming) {
            foreach ($this->Container->ContinuousData->getPropertyNamesOfArrays() as $key) {
                // TSC: do not delete here heart-rate and temperature
                // before the first lap is reading the both values are already written
                if ($key != 'Temperature' && $key != 'HeartRate') {
                    $this->Container->ContinuousData->{$key} = [];
                }
            }

            $this->IsSwimming = true;
        }

        $this->Container->ContinuousData->Strokes[] = isset($this->Values['total_strokes']) ? $this->integer('total_strokes') : null;

        // #TSC: if there is a rest/pause-lap ("length_type=0=idle" means nothink happens in this interval), set the BREAK-type
        $stroketype = isset($this->Values['swim_stroke']) ? $this->integer('swim_stroke') : null;
        if ($stroketype == null && isset($this->Values['length_type']) && $this->Values['length_type'][0] == '0') {
            $this->Container->ContinuousData->StrokeType[] = StrokeType::Break->value;
        } else {
            $this->Container->ContinuousData->StrokeType[] = $stroketype;
        }

        $this->Container->ContinuousData->Cadence[] = isset($this->Values['avg_swimming_cadence']) ? $this->integer('avg_swimming_cadence') : null;

        if ($this->Container->ContinuousData->Time === []) {
            // at first time set the start time and the first "round/lane" duration
            $this->Container->Metadata->setTimestampAndTimezoneOffsetWithUtcFixFrom($this->text('start_time'));
            $this->Container->ContinuousData->Time[] = round($this->integer('total_timer_time') / 1000);
        } else {
            // save the duration of this lane
            $this->Container->ContinuousData->Time[] = end($this->Container->ContinuousData->Time) + round($this->integer('total_timer_time') / 1000);
        }

        // #TSC: calculate the heart-rate / temp for this lane
        if (isset($this->Values['start_time'][0]) && isset($this->Values['total_timer_time'][0])) {
            $this->setSwimAdditionalInfos();
        }
    }

    /**
     * set the heartrate and temperature of the "record" sets to the swim-lanes.
     * for example we have swim 80 lanes, we have 80 "NAME=length"-records but 8000 "NAME=record"-records.
     * so we must "map" per time of the start-/stop-time of the lane and the "NAME=record" timestamps with "NAME=record" belongs to which lane ans build the average.
     * #TSC
     */
    private function setSwimAdditionalInfos(): void
    {
        // get start- and end-time of this lane
        $startTime = $this->integer('start_time');
        $endTime = (int) ($startTime + round($this->integer('total_timer_time') / 1000));

        // get the relevant records-times for this lane (inside the start/end-time)
        $recordTimes = array_filter($this->RecordTime, fn ($v, $k): bool => isset($v) && $v >= $startTime && $v <= $endTime, ARRAY_FILTER_USE_BOTH);

        // get the indexes of recordTimes to find the corresponing heartrate and temperature
        $heartsVal = [];
        $tempVal = [];
        foreach (array_keys($recordTimes) as &$i) {
            if (isset($this->Container->ContinuousData->HeartRate[$i])) {
                $heartsVal[] = $this->Container->ContinuousData->HeartRate[$i];
            }

            if (isset($this->Container->ContinuousData->Temperature[$i])) {
                $tempVal[] = $this->Container->ContinuousData->Temperature[$i];
            }
        }

        // calculate the avg of the current lane
        if (count($heartsVal) > 0) {
            $this->SwimHeartrate[] = round(array_sum($heartsVal) / count($heartsVal));
        } else {
            $this->SwimHeartrate[] = null;
        }

        if (count($tempVal) > 0) {
            $this->SwimTemperature[] = round(array_sum($tempVal) / count($tempVal));
        } else {
            $this->SwimTemperature[] = null;
        }
    }

    private function readHRV(): void
    {
        if (! $this->IsPaused) {
            $values = explode(',', $this->text('time'));

            foreach ($values as $value) {
                if ($value !== '65535') {
                    $this->Container->RRIntervals[] = 1000 * (float) substr($value, 0, -2);
                }
            }
        }
    }

    /**
     * Determines the canonical sport name.
     */
    private function getSportNameFor(InternalSport $internalSport, string $fitSportName): string
    {
        if ($internalSport === InternalSport::Bouldering) {
            return 'Bouldering';
        }

        if ($internalSport === InternalSport::ClimbingIndoor) {
            return 'Indoor Climbing';
        }

        return $fitSportName;
    }

    /**
     * Removes quotation marks added by the FIT converter.
     */
    private function normalizeSportName(string $name): string
    {
        return trim($name, "\" \t\n\r\0\x0B");
    }

    /**
     * #TSC
     * is lap active or pause/rest.
     * primary for swimming.
     */
    private function isActiveLap(): bool
    {
        // this is for lap and StrokeType::Break (for lanes) can't be used here
        return ! ($this->IsSwimming && isset($this->Values['total_distance']) && $this->Values['total_distance'][0] == '0' && isset($this->Values['total_strokes']) && $this->Values['total_strokes'][0] == '0');
    }

    /**
     * read some info from the workout.
     * #TSC
     */
    private function readWorkout(): void
    {
        // #TSC: set workout-name to end of the notes
        if (isset($this->Values['wkt_name'])) {
            // remove leading "
            $n = ltrim($this->text('wkt_name', 0), '"');
            $n = rtrim($n, '"');

            $v = 'Workout name: ' . $n;
            if (! empty($this->Container->Metadata->getNotes())) {
                $v = $this->Container->Metadata->getNotes() . "\n" . $v;
            }

            $this->Container->Metadata->setNotes($v);
            $this->Container->Metadata->setWorkoutName($n);

            if ($this->Container->Metadata->getDescription() === '') {
                $this->Container->Metadata->setDescription($n);
            }
        }
    }

    /**
     * read some info from the split.
     * this can include Garmins PacePro or infos about Walk/Inactiv/Run
     * #TSC
     */
    private function readSplit(): void
    {
        if (! isset($this->Values['split_type']) || ! isset($this->Values['total_timer_time'])) {
            return;
        }

        $split_type = $this->Values['split_type'][0];
        $total_timer_time_s = (int) (round($this->integer('total_timer_time') / 1000));

        // pace-pro
        if ($split_type == 0
            && isset($this->Values['total_distance'])
            && isset($this->Values['pacep_plan_duration']) && isset($this->Values['pacep_plan_distance'])) {
            // init value
            $this->Container->ActivityData->PaceGoal ??= [];
            $split = [];
            // real running values
            $split['t_s'] = $total_timer_time_s;
            $split['dist_m'] = round($this->integer('total_distance') / 100);
            // pace-pro plan values
            $split['pp_t_s'] = round($this->integer('pacep_plan_duration') / 1000);
            $split['pp_dist_m'] = round($this->integer('pacep_plan_distance') / 100);
            // add it to the existing JSON array
            $this->Container->ActivityData->PaceGoal[] = $split;
            return;
        }

        // initialize the values for run/walk/stand
        if ($this->Container->FitDetails->RunTime === null
            && (in_array($split_type, [17, 18, 22]))) {
            $this->Container->FitDetails->RunTime = 0;
            $this->Container->FitDetails->WalkTime = 0;
            $this->Container->FitDetails->StandTime = 0;
        }

        // cumulate run/walk/stand
        switch ($split_type) {
            case 17: // run time
                $this->Container->FitDetails->RunTime += $total_timer_time_s;
                return;
            case 18: // walk time
                $this->Container->FitDetails->WalkTime += $total_timer_time_s;
                return;
            case 22: // stand time
                $this->Container->FitDetails->StandTime += $total_timer_time_s;
                return;
        }
    }

    /**
     * read some info from the time_in_zone.
     * #TSC
     */
    private function readTimeInZone(): void
    {
        // there is a time_in_zone for every lap and one for the whole session
        if (isset($this->Values['reference_mesg']) && $this->Values['reference_mesg'][1] == 'session') {
            // max hr of the user
            if (isset($this->Values['max_hr']) && $this->Values['max_hr'][0] != 0) {
                $this->Container->ActivityData->MaxHeartRateUser = $this->integer('max_hr');
            }

            // the zones: example "104,129,144,153,160,182"
            if (isset($this->Values['hr_zone_high_boundary'])) {
                $this->Container->ActivityData->HeartRateZoneBounds = NumericStringConverter::toNumbers(
                    explode(',', $this->text('hr_zone_high_boundary'))
                );
            }

            // time in zones: example "19.997 s,160.374 s,604.612 s,1754.220 s,2425.061 s,1260.011 s,0.000 s"
            if (isset($this->Values['time_in_hr_zone'])) {
                $str = $this->text('time_in_hr_zone');
                // remove the unit
                $str = str_replace(' s', '', $str);

                $this->Container->FitDetails->SecondsInHrZones = array_map(
                    static fn (string $seconds): float => round((float) $seconds),
                    explode(',', $str)
                );
            }

            /*
            the mapping of the examples values are
            hr_zone_high_boundary (bpm)  104 129 144  153  160  182
            time_in_hr_zone (seconds)     20 160 605 1754 2425 1260 0
            Bereich 1   104 - 128 bpm Warm up   =>  160s =  2:40
            Bereich 2   129 - 143 bpm Leicht    =>  605s = 10:05
            Bereich 3   144 - 152 bpm Aerob     => 1754s = 29:14
            Bereich 4   153 - 159 bpm Intensiv  => 2425s = 40:25
            Bereich 5   > 160 bpm      Maximal  => 1260s = 21:00
            <104 there is no presentation in garmin connect and for >182 now seconds availabe (and i think the max HR shall be set)
            */
        }
    }
}
