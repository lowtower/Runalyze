<?php

declare(strict_types=1);

namespace App\Component\Dataset;

use InvalidArgumentException;
use Symfony\Contracts\Translation\TranslatorInterface;

class DatasetConfiguration
{
    /**
     * @param array<int, array<string, mixed>> $Data
     */
    public function __construct(
        protected array $Data,
        private readonly bool $isShared = false,
        private readonly bool $isDefault = false
    ) {}

    /**
     * @param list<array<string, mixed>> $rows
     */
    public static function fromRows(array $rows, TranslatorInterface $translator, bool $fallbackToDefault = true, bool $isShared = false): self
    {
        if ($rows === [] && $fallbackToDefault) {
            return new self(self::defaultData($translator), $isShared, isDefault: true);
        }

        $data = [];
        foreach ($rows as $row) {
            $key = DatasetKey::tryFrom((int) $row['keyid']);
            if ($key !== null) {
                $data[$key->value] = $row;
            }
        }

        return new self($data, $isShared);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function defaultData(TranslatorInterface $translator): array
    {
        $keys = [
            DatasetKey::Setting->value => true,
            DatasetKey::Sport->value => true,
            DatasetKey::Title->value => true,
            DatasetKey::Distance->value => true,
            DatasetKey::Duration->value => true,
            DatasetKey::Pace->value => true,
            DatasetKey::Elevation->value => true,
            DatasetKey::Energy->value => true,
            DatasetKey::HeartrateAverage->value => true,
            DatasetKey::VO2maxIcon->value => true,
            DatasetKey::VO2maxValue->value => true,
            DatasetKey::Trimp->value => true,
            DatasetKey::Daytime->value => false,
            DatasetKey::SharedLink->value => false,
            DatasetKey::Weather->value => false,
            DatasetKey::Temperature->value => false,
            DatasetKey::HeatIndex->value => false,
            DatasetKey::WindChill->value => false,
            DatasetKey::Wind->value => false,
            DatasetKey::Humidity->value => false,
            DatasetKey::AirPressure->value => false,
            DatasetKey::Type->value => false,
            DatasetKey::ElapsedTime->value => false,
            DatasetKey::HeartrateMaximum->value => false,
            DatasetKey::HeartrateAverageActive->value => false,
            DatasetKey::ClimbScore->value => false,
            DatasetKey::PercentageHilly->value => false,
            DatasetKey::Gradient->value => false,
            DatasetKey::Splits->value => false,
            DatasetKey::TrainingPartner->value => false,
            DatasetKey::Route->value => false,
            DatasetKey::Power->value => false,
            DatasetKey::Cadence->value => false,
            DatasetKey::StrideLength->value => false,
            DatasetKey::TotalStrokes->value => false,
            DatasetKey::TotalCycles->value => false,
            DatasetKey::Groundcontact->value => false,
            DatasetKey::GroundcontactBalance->value => false,
            DatasetKey::VerticalOscillation->value => false,
            DatasetKey::VerticalRatio->value => false,
            DatasetKey::FlightTime->value => false,
            DatasetKey::FlightRatio->value => false,
            DatasetKey::AverageImpactGs->value => false,
            DatasetKey::AverageBrakingGs->value => false,
            DatasetKey::AverageFootstrikeType->value => false,
            DatasetKey::AveragePronationExcursion->value => false,
            DatasetKey::FitVO2maxEstimate->value => false,
            DatasetKey::FitPerformanceCondition->value => false,
            DatasetKey::FitPerformanceConditionStart->value => false,
            DatasetKey::FitPerformanceConditionEnd->value => false,
            DatasetKey::FitRecoveryTime->value => false,
            DatasetKey::FitHrvAnalysis->value => false,
            DatasetKey::FitTrainingEffect->value => false,
            DatasetKey::FitAnaerobicTrainingEffect->value => false,
            DatasetKey::Swolf->value => false,
            DatasetKey::Tags->value => false,
            DatasetKey::CompleteEquipment->value => false,
            DatasetKey::MainEquipment->value => false,
            DatasetKey::RPE->value => false,
            DatasetKey::RaceResult->value => false,
            DatasetKey::Tools->value => false,
            DatasetKey::AverageRespirationRate->value => false,
            DatasetKey::FitLoadPeak->value => false,
            DatasetKey::OpenTab->value => false,
            DatasetKey::FitTrainingEffectBenefit->value => false,
            DatasetKey::WithGoal->value => false,
        ];

        $data = [];
        foreach ($keys as $keyId => $active) {
            $column = DatasetKey::from($keyId)->column($translator);
            $data[$keyId] = [
                'active' => $active,
                'style' => $column->defaultCssStyle(),
                'privacy' => $column->isPublicByDefault(),
                'privacyOption' => $column->hasPrivacyOption(),
            ];
        }

        return $data;
    }

    public function isDefault(): bool
    {
        return $this->isDefault;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function data(): array
    {
        return $this->Data;
    }

    public function isEmpty(): bool
    {
        return $this->Data === [];
    }

    /**
     * @return list<DatasetKey>
     */
    public function activeKeys(): array
    {
        $activeKeys = [];
        foreach ($this->Data as $keyId => $keyData) {
            if (((bool) $keyData['privacy'] || ! $this->isShared) && $keyData['active'] == 1) {
                $activeKeys[] = DatasetKey::from($keyId);
            }
        }

        return $activeKeys;
    }

    /**
     * @return list<DatasetKey>
     */
    public function allKeys(): array
    {
        return array_map(DatasetKey::from(...), array_keys($this->Data));
    }

    public function exists(DatasetKey $key): bool
    {
        return isset($this->Data[$key->value]);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function isActive(DatasetKey $key): bool
    {
        return $this->keyData($key)['active'] == 1;
    }

    /**
     * @throws InvalidArgumentException
     */
    public function getStyle(DatasetKey $key): string
    {
        return (string) $this->keyData($key)['style'];
    }

    /**
     * @return array<string, mixed>
     * @throws InvalidArgumentException
     */
    private function keyData(DatasetKey $key): array
    {
        if (! isset($this->Data[$key->value])) {
            throw new InvalidArgumentException('The configuration has no column "' . $key->name . '".');
        }

        return $this->Data[$key->value];
    }
}
