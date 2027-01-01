<?php

declare(strict_types=1);

namespace App\Services\Dataset;

use App\Component\Dataset\DatasetConfiguration;
use App\Component\Dataset\DatasetKey;
use App\Entity\Account;
use App\Entity\Dataset;
use App\Repository\DatasetRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * Columns in the lists of activities. The menu of an activity is not offered, because it is no value.
 */
final readonly class ColumnSelection
{
    /**
     * Columns that are always in front of all others
     */
    private const array FIXED_KEYS = [DatasetKey::Sport->value, DatasetKey::Title->value];

    public function __construct(
        private DatasetRepository $datasetRepository,
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $translator
    ) {}

    /**
     * @return array{selected: array<int, string>, available: array<int, string>, fixed: list<int>} labels by key, selected ones in the order of the table
     */
    #[AsTwigFunction(name: 'dataset_columns')]
    public function choices(Account $account): array
    {
        $choices = [
            'selected' => [],
            'available' => [],
        ];

        foreach ($this->datasets($account) as $dataset) {
            $key = DatasetKey::tryFrom($dataset->getKeyId());
            if ($key instanceof DatasetKey && $key !== DatasetKey::Setting) {
                $choices[$dataset->getActive() ? 'selected' : 'available'][$key->value] = $key->column($this->translator)
                    ->label();
            }
        }

        asort($choices['available'], SORT_NATURAL | SORT_FLAG_CASE);
        $fixed = array_intersect_key($choices['selected'], array_flip(self::FIXED_KEYS));
        ksort($fixed);

        return [
            'selected' => $fixed + $choices['selected'],
            'available' => $choices['available'],
            'fixed' => self::FIXED_KEYS,
        ];
    }

    /**
     * @param array<int, int> $positions positions of the selected columns by key, unknown keys are ignored
     */
    public function save(Account $account, array $positions): void
    {
        asort($positions);
        $order = array_flip(array_keys($positions));
        $datasets = $this->datasets($account);
        usort($datasets, static fn (Dataset $a, Dataset $b): int => ($order[$a->getKeyId()] ?? PHP_INT_MAX) <=> ($order[$b->getKeyId()] ?? PHP_INT_MAX));

        foreach ($datasets as $position => $dataset) {
            if ($dataset->getKeyId() !== DatasetKey::Setting->value) {
                $dataset->setActive(isset($order[$dataset->getKeyId()]));
            }

            $this->entityManager->persist($dataset->setPosition($position + 1));
        }

        $this->entityManager->flush();
    }

    /**
     * Restores the default columns, their order and their styles. What others can see stays as it is.
     */
    public function reset(Account $account): void
    {
        $defaults = DatasetConfiguration::fromRows([], $this->translator)->data();
        $positions = array_flip(array_keys($defaults));

        foreach ($this->datasets($account) as $dataset) {
            $default = $defaults[$dataset->getKeyId()] ?? null;
            if ($default !== null) {
                $this->entityManager->persist($dataset
                    ->setActive((bool) $default['active'])
                    ->setStyle((string) $default['style'])
                    ->setPosition($positions[$dataset->getKeyId()] + 1));
            }
        }

        $this->entityManager->flush();
    }

    /**
     * Columns without a saved setting are added, active only if the account has no settings at all.
     *
     * @return list<Dataset>
     */
    private function datasets(Account $account): array
    {
        $datasets = array_values($this->datasetRepository->findAllFor($account));
        $savedKeys = array_map(static fn (Dataset $dataset): int => $dataset->getKeyId(), $datasets);

        foreach (DatasetConfiguration::fromRows([], $this->translator)->data() as $keyId => $default) {
            if (! in_array($keyId, $savedKeys, true)) {
                $datasets[] = new Dataset()
                    ->setAccount($account)
                    ->setKeyId($keyId)
                    ->setActive($savedKeys === [] && $default['active'])
                    ->setPrivacy((bool) $default['privacy'])
                    ->setStyle((string) $default['style']);
            }
        }

        return $datasets;
    }
}
