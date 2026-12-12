<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Contracts\Translation\TranslatorInterface;

final class DatasetQuery extends AbstractDatasetQuery
{
    public function __construct(
        private readonly Connection $connection,
        DatasetConfiguration $configuration,
        int $accountId,
        TranslatorInterface $translator,
        string $databasePrefix,
        private readonly bool $elevationCorrection
    ) {
        parent::__construct($configuration, $accountId, $translator, $databasePrefix);
    }

    protected function usesElevationCorrection(): bool
    {
        return $this->elevationCorrection;
    }

    /**
     * @param array<string, int> $parameters
     * @return list<array<string, mixed>>
     */
    protected function fetchRows(string $sql, array $parameters): array
    {
        return $this->connection->fetchAllAssociative($sql, $parameters, array_fill_keys(array_keys($parameters), ParameterType::INTEGER));
    }
}
