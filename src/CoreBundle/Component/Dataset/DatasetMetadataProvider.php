<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityTypeDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\EquipmentDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\TagDetails;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;

interface DatasetMetadataProvider
{
    public function sport(int $sportid): SportDetails;

    public function type(int $typeid): ActivityTypeDetails;

    public function equipment(int $equipmentid): EquipmentDetails;

    public function tag(int $tagid): TagDetails;
}
