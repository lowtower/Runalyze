<?php

namespace Runalyze\Dataset;

use PDO;
use PDOStatement;
use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetQuery;
use Runalyze\Configuration as LegacyConfiguration;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Compatibility adapter for legacy PDO consumers.
 */
class Query extends AbstractDatasetQuery
{
    public function __construct(
        Configuration $Configuration,
        private readonly PDO $PDO,
        int $AccountID,
        ?TranslatorInterface $translator = null
    ) {
        parent::__construct($Configuration, $AccountID, $translator ?? TranslatorRegistry::translator(), PREFIX);
    }

    public function statementToFetchActivities(int $timeStart, int $timeEnd, ?int $sportId = null, bool $allKeys = false): PDOStatement
    {
        return $this->execute(...$this->activityQuery($timeStart, $timeEnd, $sportId, $allKeys));
    }

    public function statementToFetchActivitySports(int $timeStart, int $timeEnd, ?int $sportIdSelected): PDOStatement
    {
        return $this->execute(...$this->activitySportsQuery($timeStart, $timeEnd, $sportIdSelected));
    }

    protected function usesElevationCorrection(): bool
    {
        return LegacyConfiguration::VO2max($this->translator)->useElevationCorrection();
    }

    /**
     * @param array<string, int> $parameters
     * @return list<array<string, mixed>>
     */
    protected function fetchRows(string $sql, array $parameters): array
    {
        return $this->execute($sql, $parameters)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array<string, int> $parameters
     */
    private function execute(string $sql, array $parameters): PDOStatement
    {
        $statement = $this->PDO->prepare($sql);
        foreach ($parameters as $name => $value) {
            $statement->bindValue($name, $value, PDO::PARAM_INT);
        }

        $statement->execute();

        return $statement;
    }
}
