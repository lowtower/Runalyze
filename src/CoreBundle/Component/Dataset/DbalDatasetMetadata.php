<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Runalyze\Model\Equipment\Entity as EquipmentEntity;
use Runalyze\Model\Sport\Entity as SportEntity;
use Runalyze\Model\Tag\Entity as TagEntity;
use Runalyze\Model\Type\Entity as TypeEntity;

final class DbalDatasetMetadata implements DatasetMetadataProvider
{
    /**
     * @var array<string, array<int, array<string, mixed>>>
     */
    private array $rows = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly int $accountId,
        private readonly string $tablePrefix
    ) {}

    public function sport(int $sportid): SportEntity
    {
        return new SportEntity($this->row('sport', $sportid));
    }

    public function type(int $typeid): TypeEntity
    {
        return new TypeEntity($this->row('type', $typeid));
    }

    public function equipment(int $equipmentid): EquipmentEntity
    {
        return new EquipmentEntity($this->row('equipment', $equipmentid));
    }

    public function tag(int $tagid): TagEntity
    {
        return new TagEntity($this->row('tag', $tagid));
    }

    /**
     * @param 'sport'|'type'|'equipment'|'tag' $table
     * @return array<string, mixed>
     */
    private function row(string $table, int $id): array
    {
        if (! isset($this->rows[$table])) {
            $this->rows[$table] = [];

            foreach ($this->connection->fetchAllAssociative(
                'SELECT * FROM `' . $this->tablePrefix . $table . '` WHERE `accountid` = ?',
                [$this->accountId],
                [ParameterType::INTEGER]
            ) as $row) {
                $this->rows[$table][(int) $row['id']] = $row;
            }
        }

        return $this->rows[$table][$id] ?? [];
    }
}
