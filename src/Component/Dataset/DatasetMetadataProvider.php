<?php

declare(strict_types=1);

namespace App\Component\Dataset;

use App\Component\Activity\ActivityTypeDetails;
use App\Component\Activity\EquipmentDetails;
use App\Component\Activity\TagDetails;
use App\Component\Sport\SportDetails;

interface DatasetMetadataProvider
{
    public function sport(int $sportid): SportDetails;

    public function type(int $typeid): ActivityTypeDetails;

    public function equipment(int $equipmentid): EquipmentDetails;

    public function tag(int $tagid): TagDetails;

    /**
     * @return array<int, int|float> seconds by heart rate [bpm], empty without usable data
     */
    public function heartRateHistogram(int $activityId): array;

    /**
     * @return array<int, int|float> seconds by pace [s/km], 0 without movement, empty without usable data
     */
    public function paceHistogram(int $activityId): array;
}
