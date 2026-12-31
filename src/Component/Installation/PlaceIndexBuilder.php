<?php

declare(strict_types=1);

namespace App\Component\Installation;

use RuntimeException;
use SQLite3;
use SQLite3Stmt;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use ZipArchive;

/**
 * Creates the place index from the archive "cities500.zip" of GeoNames.
 * City districts get the name of their municipality, if the data assigns them to one.
 *
 * @see https://download.geonames.org/export/dump/readme.txt
 */
#[Exclude]
final readonly class PlaceIndexBuilder
{
    private const string ENTRY = 'cities500.txt';

    private const int COLUMNS = 19;

    private const string DISTRICT = 'PPLX';

    /**
     * Abandoned, destroyed and historical places
     */
    private const array EXCLUDED_FEATURE_CODES = ['PPLCH', 'PPLH', 'PPLQ', 'PPLW'];

    /**
     * @throws RuntimeException
     */
    public function build(string $archive, string $target): void
    {
        $zip = new ZipArchive();
        if ($zip->open($archive, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Invalid place archive.');
        }

        try {
            $stream = $zip->getStream(self::ENTRY);
            if ($stream === false) {
                throw new RuntimeException('The place archive has no ' . self::ENTRY . '.');
            }

            $database = new SQLite3($target);
            try {
                $this->fill($database, $stream);
            } finally {
                $database->close();
                fclose($stream);
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * @param resource $stream
     *
     * @throws RuntimeException
     */
    private function fill(SQLite3 $database, $stream): void
    {
        $database->enableExceptions(true);
        $database->exec('BEGIN');
        $database->exec('CREATE TABLE places (latitude REAL, longitude REAL, name TEXT, PRIMARY KEY (latitude, longitude, name)) WITHOUT ROWID');
        $statement = $database->prepare('INSERT OR IGNORE INTO places VALUES (:latitude, :longitude, :name)');
        assert($statement instanceof SQLite3Stmt);

        $districts = [];
        $municipalities = [];
        while (($line = fgets($stream)) !== false) {
            $columns = explode("\t", $line);
            if (count($columns) !== self::COLUMNS || $columns[1] === '' || ! is_numeric($columns[4]) || ! is_numeric($columns[5])) {
                throw new RuntimeException('Unexpected format of the place data.');
            }
            if (in_array($columns[7], self::EXCLUDED_FEATURE_CODES, true)) {
                continue;
            }

            // Country and four levels of administrative codes. Without the third level, the area is too large.
            $area = $columns[12] === '' ? null : implode('.', [$columns[8], ...array_slice($columns, 10, 4)]);
            if ($columns[7] === self::DISTRICT) {
                $districts[] = [(float) $columns[4], (float) $columns[5], $columns[1], $area];
                continue;
            }

            $population = (int) $columns[14];
            if ($area !== null && $population >= ($municipalities[$area][0] ?? 0)) {
                $municipalities[$area] = [$population, $columns[1]];
            }
            $this->insert($statement, (float) $columns[4], (float) $columns[5], $columns[1]);
        }
        if (! feof($stream)) {
            throw new RuntimeException('The place archive is damaged.');
        }
        foreach ($districts as [$latitude, $longitude, $name, $area]) {
            $this->insert($statement, $latitude, $longitude, $municipalities[$area ?? ''][1] ?? $name);
        }
        $database->exec('COMMIT');
    }

    private function insert(SQLite3Stmt $statement, float $latitude, float $longitude, string $name): void
    {
        $statement->bindValue(':latitude', $latitude, SQLITE3_FLOAT);
        $statement->bindValue(':longitude', $longitude, SQLITE3_FLOAT);
        $statement->bindValue(':name', $name, SQLITE3_TEXT);
        $statement->execute();
    }
}
