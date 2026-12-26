<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryGroup;

use App\Entity\Account;
use App\Form\Tools\Anova\AnovaData;
use App\Repository\TypeRepository;
use Doctrine\ORM\QueryBuilder;

class Type implements QueryGroupInterface
{
    public function __construct(
        private readonly TypeRepository $typeRepository
    ) {}

    public function addSelectionToQuery(QueryBuilder $queryBuilder, string $alias, string $as, string $sportAlias): void
    {
        $queryBuilder
            ->addSelect(sprintf('%s.id as %s', 'ty', $as))
            ->join(sprintf('%s.type', $alias), 'ty')
        ;
    }

    /**
     * @return array<int|string, string>
     */
    public function loadAllGroups(Account $account, AnovaData $anovaData): array
    {
        $groups = [];
        $sports = $anovaData->getSport();

        foreach ($this->typeRepository->findAllFor($account) as $type) {
            foreach ($sports as $sport) {
                if ($sport->getId() == $type->getSport()->getId()) {
                    $groups[$type->requireId()] = $type->getName();
                    break;
                }
            }
        }

        return $groups;
    }

    public function showEmptyGroups(): bool
    {
        return true;
    }
}
