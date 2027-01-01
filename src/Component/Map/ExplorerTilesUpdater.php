<?php

declare(strict_types=1);

namespace App\Component\Map;

use App\Entity\Route;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use JsonException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Stores the visited tiles of routes from before the tiles were introduced, new routes get them from the entity.
 */
final readonly class ExplorerTilesUpdater
{
    /**
     * Positions of all routes of a large account do not fit into memory.
     */
    private const int BATCH_SIZE = 100;

    public function __construct(
        private Connection $connection,
        #[Autowire(param: 'app.database_prefix')]
        private string $databasePrefix
    ) {}

    /**
     * An interrupted calculation can be started again, because finished routes are skipped.
     *
     * @return int number of updated routes
     * @throws JsonException
     */
    public function calculateMissing(int $accountId): int
    {
        $table = '`' . $this->databasePrefix . 'route`';
        $missing = $this->connection->fetchFirstColumn(
            'SELECT `id` FROM ' . $table . ' WHERE ' . $this->isMissing() . ' ORDER BY `id`',
            [$accountId],
            [ParameterType::INTEGER]
        );

        foreach (array_chunk($missing, self::BATCH_SIZE) as $ids) {
            $geohashes = $this->connection->fetchAllKeyValue(
                'SELECT `id`, `geohashes` FROM ' . $table . ' WHERE `accountid` = ? AND `id` IN (?)',
                [$accountId, $ids],
                [ParameterType::INTEGER, ArrayParameterType::INTEGER]
            );
            foreach ($geohashes as $id => $line) {
                $route = new Route()->setGeohashes(GeohashLine::extend(explode('|', (string) $line)));
                $route->synchronizeMinMaxGeohashIfRequired();
                $this->connection->executeStatement(
                    'UPDATE ' . $table . ' SET `tiles` = ? WHERE `id` = ?',
                    [json_encode($route->getTiles() ?? [], JSON_THROW_ON_ERROR), $id],
                    [ParameterType::STRING, ParameterType::INTEGER]
                );
            }
        }

        return count($missing);
    }

    public function hasRoutesWithoutTiles(int $accountId): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM `' . $this->databasePrefix . 'route` WHERE ' . $this->isMissing() . ' LIMIT 1',
            [$accountId],
            [ParameterType::INTEGER]
        ) !== false;
    }

    private function isMissing(): string
    {
        return "`accountid` = ? AND `geohashes` <> '' AND `tiles` IS NULL";
    }
}
