<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\LapIntensity;

/**
 * Parser for workout_step's of a FIT file.
 * "workout_step" holds values to a detailed type of a lap (like warmup, recovery ...) and "custom target zones" for preconfigured trainings.
 * laps in the FIT file has a reference to a "workout_step".
 * #TSC
 */
final class FitWorkoutStep
{
    public const string ADD_TARGET_SPEED = 'FIT target speed';

    public const string ADD_TARGET_HR = 'FIT target HR';

    public const string ADD_TARGET_CADENCE = 'FIT target cadence';

    public const string ADD_TARGET_POWER = 'FIT target power';

    /**
     * @var array<int, LapIntensity|null> array of LapIntensity|null can contain null values
     */
    private array $intensitys = [];

    /**
     * @var array<int, array<string, float|int>> low/high of a target
     */
    private array $targets = [];

    private bool $hasTarget = false;

    /**
     * has intensity data.
     * @param int $index
     */
    public function getIntensity($index): ?LapIntensity
    {
        return $this->intensitys[$index] ?? null;
    }

    /**
     * get array for split-additionals.
     * @param int $index
     * @return array<string, float|int>|null
     */
    public function getSplitAdditionals($index): ?array
    {
        return ! empty($this->targets[$index]) ? $this->targets[$index] : null;
    }

    /**
     * Collect workout-step information.
     *
     * @param array<string, mixed> $values
     */
    public function collectWorkoutstep(array $values): void
    {
        // intensity (like warmup, cooldown ...)
        if (isset($values['intensity'][0])) {
            $this->intensitys[] = LapIntensity::tryFromFit((int) $values['intensity'][0]);
        } else {
            // the workout steps of type "repeat_steps" has no intensity, but are needed in the array for correct indexing
            $this->intensitys[] = null;
        }

        // custom targets (pace or heart-rate) with low and high bounds
        $target = [];
        if (isset($values['custom_target_speed_low'][0])) {
            $target[self::ADD_TARGET_SPEED . ' low'] = round($values['custom_target_speed_low'][0] / 1000, 3); // unit m/s
            $this->hasTarget = true;
        } elseif (isset($values['custom_target_heart_rate_low'][0])) {
            $target[self::ADD_TARGET_HR . ' low'] = (int) $values['custom_target_heart_rate_low'][0];
            $this->hasTarget = true;
        } elseif (isset($values['custom_target_cadence_low'][0])) {
            $target[self::ADD_TARGET_CADENCE . ' low'] = (int) $values['custom_target_cadence_low'][0];
            $this->hasTarget = true;
        } elseif (isset($values['custom_target_power_low'][0])) {
            $target[self::ADD_TARGET_POWER . ' low'] = (int) $values['custom_target_power_low'][0];
            $this->hasTarget = true;
        }

        if (isset($values['custom_target_speed_high'][0])) {
            $target[self::ADD_TARGET_SPEED . ' high'] = round($values['custom_target_speed_high'][0] / 1000, 3); // unit m/s
            $this->hasTarget = true;
        } elseif (isset($values['custom_target_heart_rate_high'][0])) {
            $target[self::ADD_TARGET_HR . ' high'] = (int) $values['custom_target_heart_rate_high'][0];
            $this->hasTarget = true;
        } elseif (isset($values['custom_target_cadence_high'][0])) {
            $target[self::ADD_TARGET_CADENCE . ' high'] = (int) $values['custom_target_cadence_high'][0];
            $this->hasTarget = true;
        } elseif (isset($values['custom_target_power_high'][0])) {
            $target[self::ADD_TARGET_POWER . ' high'] = (int) $values['custom_target_power_high'][0];
            $this->hasTarget = true;
        }

        $this->targets[] = $target;
    }

    public function hasCustomTarget(): bool
    {
        return $this->hasTarget;
    }
}
