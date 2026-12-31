<?php

declare(strict_types=1);

namespace App\Services\Import;

use RuntimeException;
use SQLite3;
use SQLite3Stmt;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final readonly class PolygonLookup
{
    public const string RELEASE = '2026f';

    public const string DIGEST = '2d160501c844d382233f30b0cd0db2533fe17f93a118a3d38959fe73e3ac20c3';

    private SQLite3Stmt $blocks;

    /**
     * @throws RuntimeException
     */
    public function __construct(SQLite3 $database)
    {
        $database->enableExceptions(true);
        if ($database->querySingle('SELECT sha256 FROM source') !== self::DIGEST) {
            throw new RuntimeException('Unexpected timezone source.');
        }

        $statement = $database->prepare(<<<'SQL'
            SELECT polygon, tzid, points FROM bounds JOIN edges USING (id)
            WHERE west <= :x AND east >= :x AND south <= :y AND north >= :y
            SQL);
        assert($statement instanceof SQLite3Stmt);
        $this->blocks = $statement;
    }

    /**
     * @return list<string>
     *
     * @throws RuntimeException
     */
    public function zones(float $x, float $y): array
    {
        if (! is_finite($x) || ! is_finite($y) || abs($x) > 180 || abs($y) > 90) {
            return [];
        }

        $this->blocks->bindValue(':x', $x, SQLITE3_FLOAT);
        $this->blocks->bindValue(':y', $y, SQLITE3_FLOAT);
        $rows = $this->blocks->execute();
        assert($rows !== false);
        $inside = [];
        $boundary = [];
        while ($row = $rows->fetchArray(SQLITE3_NUM)) {
            [$polygon, $zone, $data] = $row;
            if (! is_string($data) || strlen($data) < 16 || strlen($data) % 8 !== 0) {
                throw new RuntimeException('Invalid timezone block.');
            }

            /** @var array<int, int> $points */
            $points = unpack('V*', $data);
            $size = count($points);
            $a = ($points[1] - 180000000) / 1000000;
            $b = ($points[2] - 180000000) / 1000000;
            for ($i = 3; $i < $size; $i += 2) {
                $c = ($points[$i] - 180000000) / 1000000;
                $d = ($points[$i + 1] - 180000000) / 1000000;
                if (($b <= $y && $y <= $d) || ($d <= $y && $y <= $b)) {
                    $cross = ($c - $a) * ($y - $b) - ($d - $b) * ($x - $a);
                    if ($cross === 0.0 && min($a, $c) <= $x && $x <= max($a, $c)) {
                        $boundary[$polygon] = true;
                        break;
                    }

                    // Half-open intervals count shared vertices once. Holes reverse parity.
                    if (($b > $y) !== ($d > $y) && ($cross > 0) === ($d > $b)) {
                        if (isset($inside[$polygon])) {
                            unset($inside[$polygon]);
                        } else {
                            $inside[$polygon] = $zone;
                        }
                    }
                }
                $a = $c;
                $b = $d;
            }
        }
        $rows->finalize();
        $zones = array_unique(array_diff_key($inside, $boundary));
        sort($zones);

        return $zones;
    }
}
