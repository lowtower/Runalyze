<?php

declare(strict_types=1);

namespace Runalyze\Dataset;

use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetMetadataProvider;
use Runalyze\Model\Equipment\Entity as EquipmentEntity;
use Runalyze\Model\Factory;
use Runalyze\Model\Sport\Entity as SportEntity;
use Runalyze\Model\Tag\Entity as TagEntity;
use Runalyze\Model\Type\Entity as TypeEntity;
use Symfony\Contracts\Translation\TranslatorInterface;

final class LegacyDatasetMetadata implements DatasetMetadataProvider
{
    private ?Factory $factory = null;

    public function __construct(
        private readonly int $accountId,
        private readonly TranslatorInterface $translator,
        private readonly ?RunalyzeConfigurationList $configuration = null
    ) {}

    public function factory(): Factory
    {
        return $this->factory ??= new Factory($this->accountId, $this->translator, configuration: $this->configuration);
    }

    public function sport(int $sportid): SportEntity
    {
        return $this->factory()->sport($sportid);
    }

    public function type(int $typeid): TypeEntity
    {
        return $this->factory()->type($typeid);
    }

    public function equipment(int $equipmentid): EquipmentEntity
    {
        return $this->factory()->equipment($equipmentid);
    }

    public function tag(int $tagid): TagEntity
    {
        return $this->factory()->tag($tagid);
    }
}
