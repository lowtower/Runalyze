<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryGroup;

use App\Entity\Account;
use App\Form\Tools\Anova\AnovaData;
use App\Repository\EquipmentRepository;
use Doctrine\ORM\QueryBuilder;

class EquipmentType implements QueryGroupInterface
{
    public function __construct(
        protected int $EquipmentTypeId,
        private readonly EquipmentRepository $equipmentRepository
    ) {}

    public function addSelectionToQuery(QueryBuilder $queryBuilder, string $alias, string $as, string $sportAlias): void
    {
        $queryBuilder
            ->addSelect(sprintf('%s.id as %s', 'eq', $as))
            ->leftJoin(sprintf('%s.equipment', $alias), 'eq')
            ->andWhere('eq.type = :equipmentTypeId')
            ->setParameter(':equipmentTypeId', $this->EquipmentTypeId)
            ->distinct()
        ;
    }

    /**
     * @return array<int|string, string>
     */
    public function loadAllGroups(Account $account, AnovaData $anovaData): array
    {
        $groups = [];

        foreach ($this->equipmentRepository->findForTypeId($this->EquipmentTypeId, $account) as $equipment) {
            $groups[$equipment->requireId()] = $equipment->getName();
        }

        return $groups;
    }

    public function showEmptyGroups(): bool
    {
        return false;
    }
}
