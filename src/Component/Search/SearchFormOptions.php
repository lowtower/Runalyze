<?php

declare(strict_types=1);

namespace App\Component\Search;

use App\Entity\Equipment;
use App\Entity\Sport;
use App\Entity\Tag;
use App\Entity\Type;
use Doctrine\ORM\EntityManagerInterface;
use SortDirection;

final readonly class SearchFormOptions
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {}

    /**
     * @return array<string, array<int, string>>
     */
    public function forAccount(int $accountId): array
    {
        return [
            'sport' => $this->sportsForAccount($accountId),
            'type' => $this->forEntity(Type::class, 'name', $accountId),
            'equipment' => $this->forEntity(Equipment::class, 'name', $accountId),
            'tag' => $this->forEntity(Tag::class, 'tag', $accountId),
        ];
    }

    /**
     * @return array<int, string>
     */
    public function sportsForAccount(int $accountId): array
    {
        return $this->forEntity(Sport::class, 'name', $accountId);
    }

    /**
     * @param class-string $entityClass
     * @return array<int, string>
     */
    private function forEntity(string $entityClass, string $labelField, int $accountId): array
    {
        $rows = $this->entityManager->createQueryBuilder()
            ->select('choice.id', 'choice.' . $labelField . ' AS label')
            ->from($entityClass, 'choice')
            ->where('IDENTITY(choice.account) = :accountId')
            ->setParameter('accountId', $accountId)
            ->orderBy('choice.id', SortDirection::Ascending)
            ->getQuery()
            ->getArrayResult();

        $options = [];

        foreach ($rows as $row) {
            $options[(int) $row['id']] = (string) $row['label'];
        }

        return $options;
    }
}
