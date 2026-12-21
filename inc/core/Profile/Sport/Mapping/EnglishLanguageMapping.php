<?php

namespace Runalyze\Profile\Sport\Mapping;

use Runalyze\Profile\Mapping\ToInternalMappingInterface;
use Runalyze\Profile\Sport\SportProfile;

class EnglishLanguageMapping implements ToInternalMappingInterface
{
    /**
     * @var array<string, int>
     */
    protected $Mapping = [
        'run' => SportProfile::RUNNING,
        'running' => SportProfile::RUNNING,
        'cycle' => SportProfile::CYCLING,
        'cycling' => SportProfile::CYCLING,
        'bike' => SportProfile::CYCLING,
        'biking' => SportProfile::CYCLING,
        'ergometer' => SportProfile::CYCLING,
        'swim' => SportProfile::SWIMMING,
        'swimming' => SportProfile::SWIMMING,
        'hiking' => SportProfile::HIKING,
        'mountaineering' => SportProfile::MOUNTAINEERING,
        'indoorclimbing' => SportProfile::CLIMBING_INDOOR,
        'climbingindoor' => SportProfile::CLIMBING_INDOOR,
        'bouldering' => SportProfile::BOULDERING,
        'e-mtb' => SportProfile::E_MTB_MOUNTAIN,
        'hiit' => SportProfile::HIIT_CARDIO,
        'cardio' => SportProfile::HIIT_CARDIO,
    ];

    public function toInternal($value): int
    {
        $value = mb_strtolower((string) $value);

        return $this->Mapping[$value] ?? SportProfile::GENERIC;
    }
}
