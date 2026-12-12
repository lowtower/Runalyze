<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

use Runalyze\Model\Equipment\Entity as EquipmentEntity;
use Runalyze\Model\Sport\Entity as SportEntity;
use Runalyze\Model\Tag\Entity as TagEntity;
use Runalyze\Model\Type\Entity as TypeEntity;

interface DatasetMetadataProvider
{
    public function sport(int $sportid): SportEntity;

    public function type(int $typeid): TypeEntity;

    public function equipment(int $equipmentid): EquipmentEntity;

    public function tag(int $tagid): TagEntity;
}
