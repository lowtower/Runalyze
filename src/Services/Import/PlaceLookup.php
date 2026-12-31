<?php

declare(strict_types=1);

namespace App\Services\Import;

use Exception;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SQLite3;
use SQLite3Stmt;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Finds the nearest settlement in the local index, so that no other service receives the start position.
 */
class PlaceLookup
{
    private const float MAX_DISTANCE_KM = 20.0;

    private const float KM_PER_DEGREE = 111.2;

    private ?SQLite3Stmt $statement = null;

    private bool $failed = false;

    public function __construct(
        #[Autowire('%app.data_directory%/places.sqlite')]
        private readonly string $path,
        #[WithMonologChannel('activity_uploads')]
        private readonly LoggerInterface $logger = new NullLogger()
    ) {}

    public function isAvailable(): bool
    {
        return $this->findNearest(52.52, 13.405) !== null;
    }

    public function findNearest(float $latitude, float $longitude): ?string
    {
        if ($this->failed || ! is_finite($latitude) || ! is_finite($longitude)) {
            return null;
        }

        try {
            $statement = $this->statement ??= $this->prepareStatement();
            $statement->bindValue(':latitude', $latitude, SQLITE3_FLOAT);
            $statement->bindValue(':longitude', $longitude, SQLITE3_FLOAT);
            $statement->bindValue(':scale', cos(deg2rad($latitude)), SQLITE3_FLOAT);
            $statement->bindValue(':radius', self::MAX_DISTANCE_KM / self::KM_PER_DEGREE, SQLITE3_FLOAT);

            $result = $statement->execute();
            $row = $result === false ? false : $result->fetchArray(SQLITE3_NUM);
            $statement->reset();
        } catch (Exception $exception) {
            $this->failed = true;
            $this->logger->warning('Place lookup is not available. Run php bin/download-data.php places.', [
                'exception' => $exception,
            ]);

            return null;
        }

        return is_array($row) && is_string($row[0]) ? $row[0] : null;
    }

    private function prepareStatement(): SQLite3Stmt
    {
        $database = new SQLite3($this->path, SQLITE3_OPEN_READONLY);
        $database->enableExceptions(true);

        $statement = $database->prepare(<<<'SQL'
            SELECT name, (latitude - :latitude) * (latitude - :latitude)
                + (longitude - :longitude) * :scale * (longitude - :longitude) * :scale AS distance
            FROM places
            WHERE latitude BETWEEN :latitude - :radius AND :latitude + :radius AND distance <= :radius * :radius
            ORDER BY distance
            LIMIT 1
            SQL);
        assert($statement instanceof SQLite3Stmt);

        return $statement;
    }
}
