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
}
