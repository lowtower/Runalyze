<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryGroup;

use Doctrine\ORM\QueryBuilder;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Form\Tools\Anova\AnovaData;
use Runalyze\Bundle\CoreBundle\Repository\TypeRepository;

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
