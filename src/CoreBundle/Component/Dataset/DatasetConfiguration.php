<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

use InvalidArgumentException;
use Runalyze\Dataset\Keys;
use Runalyze\Profile\View\DatasetPrivacyProfile;
use Symfony\Contracts\Translation\TranslatorInterface;

class DatasetConfiguration
{
    /** @var array<int, array<string, mixed>> */
    protected array $Data = [];

    private bool $showAllKeys = false;

    private bool $isShared = false;

    /** @param array<int, array<string, mixed>> $data */
    public function __construct(array $data, bool $isShared = false)
    {
        $this->Data = $data;
        $this->isShared = $isShared;
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    public static function fromRows(array $rows, TranslatorInterface $translator, bool $fallbackToDefault = true, bool $isShared = false): self
    {
        return new self(self::dataFromRows($rows, $translator, $fallbackToDefault), $isShared);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    protected static function dataFromRows(array $rows, TranslatorInterface $translator, bool $fallbackToDefault): array
    {
        if ($rows === [] && $fallbackToDefault) {
            return self::defaultData($translator);
        }

        $data = [];
        foreach ($rows as $row) {
            $data[(int) $row['keyid']] = $row;
        }

        return $data;
    }

    /** @return array<int, array<string, mixed>> */
    protected static function defaultData(TranslatorInterface $translator): array
    {
        $keys = [
            Keys::SETTING => true,
            Keys::DAYTIME => false,
            Keys::SHARED_LINK => false,
            Keys::WEATHER => true,
            Keys::TEMPERATURE => true,
            Keys::HEAT_INDEX => false,
            Keys::WIND_CHILL => false,
            Keys::WIND => false,
            Keys::HUMIDITY => false,
            Keys::AIR_PRESSURE => false,
            Keys::TYPE => true,
            Keys::SPORT => true,
            Keys::DISTANCE => true,
            Keys::DURATION => true,
            Keys::ELAPSED_TIME => false,
            Keys::PACE => true,
            Keys::HEARTRATE_AVG => true,
            Keys::HEARTRATE_MAX => false,
            Keys::HEARTRATE_AVG_ACTIVE => false,
            Keys::ELEVATION => true,
            Keys::CLIMB_SCORE => true,
            Keys::PERCENTAGE_HILLY => false,
            Keys::GRADIENT => false,
            Keys::ENERGY => true,
            Keys::SPLITS => true,
            Keys::TITLE => true,
            Keys::TRIMP => true,
            Keys::VO2MAX_ICON => true,
            Keys::VO2MAX_VALUE => false,
            Keys::TRAININGPARTNER => false,
            Keys::ROUTE => false,
            Keys::POWER => false,
            Keys::CADENCE => false,
            Keys::STRIDE_LENGTH => false,
            Keys::TOTAL_STROKES => false,
            Keys::TOTAL_CYCLES => false,
            Keys::GROUNDCONTACT => true,
            Keys::GROUNDCONTACT_BALANCE => true,
            Keys::VERTICAL_OSCILLATION => true,
            Keys::VERTICAL_RATIO => false,
            Keys::FLIGHT_TIME => false,
            Keys::FLIGHT_RATIO => false,
            Keys::AVG_IMPACT_GS => false,
            Keys::AVG_BRAKING_GS => false,
            Keys::AVG_FOOTSTRIKE_TYPE => false,
            Keys::AVG_PRONATION_EXCURSION => false,
            Keys::FIT_VO2MAX_ESTIMATE => false,
            Keys::FIT_PERFORMANCE_CONDITION => false,
            Keys::FIT_PERFORMANCE_CONDITION_START => false,
            Keys::FIT_PERFORMANCE_CONDITION_END => false,
            Keys::FIT_RECOVERY_TIME => false,
            Keys::FIT_HRV_ANALYSIS => false,
            Keys::FIT_TRAINING_EFFECT => false,
            Keys::FIT_ANAEROBIC_TRAINING_EFFECT => false,
            Keys::SWOLF => false,
            Keys::TAGS => false,
            Keys::COMPLETE_EQUIPMENT => false,
            Keys::MAIN_EQUIPMENT => false,
            Keys::RPE => false,
            Keys::RACE_RESULT => false,
            Keys::TOOLS => false,
            Keys::AVG_RESPIRATION_RATE => false,
            Keys::FIT_LOAD_PEAK => false,
            Keys::OPEN_TAB => false,
            Keys::FIT_TRAINING_EFFECT_BENEFIT => false,
            Keys::WITH_GOAL => false,
        ];

        $data = [];
        foreach ($keys as $keyId => $active) {
            $key = Keys::get($keyId, $translator);
            $data[$keyId] = [
                'active' => $active,
                'style' => $key->defaultCssStyle(),
                'privacy' => $key->defaultPrivacy(),
                'privacyOption' => $key->hasPrivacyOption(),
            ];
        }

        return $data;
    }

    public function isDefault(): bool
    {
        return false;
    }

    /** @return array<int, array<string, mixed>> */
    public function data(): array
    {
        return $this->Data;
    }

    public function activateAllKeys(): void
    {
        $this->showAllKeys = true;
    }

    public function deactivateAllKeys(): void
    {
        $this->showAllKeys = false;
    }

    public function isEmpty(): bool
    {
        return $this->Data === [];
    }

    /** @return list<int> */
    public function activeKeys(): array
    {
        if ($this->showAllKeys) {
            return $this->allKeys();
        }

        $activeKeys = [];
        foreach ($this->Data as $keyId => $keyData) {
            if (($keyData['privacy'] != DatasetPrivacyProfile::PRIVATE_KEY || ! $this->isShared) && $keyData['active'] == 1) {
                $activeKeys[] = $keyId;
            }
        }

        return $activeKeys;
    }

    /** @return list<int> */
    public function allKeys(): array
    {
        return array_keys($this->Data);
    }

    public function exists(int|string $keyId): bool
    {
        return isset($this->Data[$keyId]);
    }

    /** @throws InvalidArgumentException */
    public function isActive(int|string $keyId): bool
    {
        return $this->keyData($keyId)['active'] == 1 || $this->showAllKeys;
    }

    /** @throws InvalidArgumentException */
    public function getStyle(int|string $keyId): string
    {
        return (string) $this->keyData($keyId)['style'];
    }

    /** @throws InvalidArgumentException */
    public function getPrivacy(int|string $keyId): int
    {
        return (int) $this->keyData($keyId)['privacy'];
    }

    /**
     * @return array<string, mixed>
     * @throws InvalidArgumentException
     */
    private function keyData(int|string $keyId): array
    {
        if (! isset($this->Data[$keyId])) {
            throw new InvalidArgumentException('Unknown dataset key "' . $keyId . '".');
        }

        return $this->Data[$keyId];
    }
}
