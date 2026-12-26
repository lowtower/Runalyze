<?php

/**
 * This file contains class::Entity
 * @package Runalyze\Model\Route
 */

namespace Runalyze\Model\Route;

use League\Geotools\Geohash\Geohash;
use Runalyze\Bundle\CoreBundle\Component\Map\GeohashLine;
use Runalyze\Model;
use Runalyze\Model\StoredSeries;

/**
 * Route entity
 *
 * @author Hannes Christiansen
 * @package Runalyze\Model\Route
 */
class Entity extends Model\EntityWithID implements Model\Loopable
{
    /**
     * Key: name
     */
    public const string NAME = 'name';

    /**
     * Key: cities
     */
    public const string CITIES = 'cities';

    /**
     * Key: distance
     */
    public const string DISTANCE = 'distance';

    /**
     * Key: elevation
     */
    public const string ELEVATION = 'elevation';

    /**
     * Key: elevation up
     */
    public const string ELEVATION_UP = 'elevation_up';

    /**
     * Key: elevation down
     */
    public const string ELEVATION_DOWN = 'elevation_down';

    /**
     * Key: geohash
     */
    public const string GEOHASHES = 'geohashes';

    /**
     * Key: elevations original
     */
    public const string ELEVATIONS_ORIGINAL = 'elevations_original';

    /**
     * Key: elevations corrected
     */
    public const string ELEVATIONS_CORRECTED = 'elevations_corrected';

    /**
     * Key: elevations source
     */
    public const string ELEVATIONS_SOURCE = 'elevations_source';

    /**
     * Key: elevations source
     */
    public const string ALTITUDE_BAROMETRIC = 'altitude_barometric';

    /**
     * Key: startpoint in geohash
     */
    public const string STARTPOINT = 'startpoint';

    /**
     * Key: endpoint in geohash
     */
    public const string ENDPOINT = 'endpoint';

    /**
     * Key: minimal longitude & latitude in geohash
     */
    public const string MIN = 'min';

    /**
     * Key: maximal longitude & latitude in geohash
     */
    public const string MAX = 'max';

    /**
     * Key: in routenet
     */
    public const string IN_ROUTENET = 'in_routenet';

    /**
     * Key: lock
     */
    public const string LOCK = 'lock';

    /**
     * Flag: ensure arrays to be equally sized
     */
    #[\Override]
    protected bool $checkArraySizes = true;

    /**
     * Construct
     * @param array<string, mixed> $data
     */
    public function __construct(array $data = [])
    {
        parent::__construct($data);

        if ($this->hasGeohashes() && ! empty($this->Data[self::GEOHASHES])) {
            $this->Data[self::GEOHASHES] = GeohashLine::extend($this->Data[self::GEOHASHES]);
        }
    }

    /**
     * @param array<string, mixed> $row stored values, which may be incomplete or invalid
     */
    public static function fromDatabase(array $row): self
    {
        $row = StoredSeries::withNumericValues($row, [self::ELEVATIONS_ORIGINAL, self::ELEVATIONS_CORRECTED]);
        $row = StoredSeries::withValidGeohashes($row, self::GEOHASHES);

        $size = count($row[self::GEOHASHES] ?? []);
        if ($size > 0 && in_array(count($row[self::ELEVATIONS_ORIGINAL] ?? []), [0, $size], true) && is_array($row[self::ELEVATIONS_CORRECTED])) {
            $row[self::ELEVATIONS_CORRECTED] = array_slice($row[self::ELEVATIONS_CORRECTED], 0, $size);
        }

        return new self(StoredSeries::withEqualSizes($row, [self::GEOHASHES, self::ELEVATIONS_ORIGINAL, self::ELEVATIONS_CORRECTED]));
    }

    /**
     * @throws \RuntimeException
     */
    protected function checkArraySizes(): void
    {
        foreach ($this->properties() as $key) {
            if ($this->isArray($key)) {
                try {
                    $count = count($this->Data[$key]);

                    if ($key == self::ELEVATIONS_CORRECTED && $this->numberOfPoints > 0 && $count > $this->numberOfPoints) {
                        $this->Data[$key] = array_slice($this->Data[$key], 0, $this->numberOfPoints);
                    } else {
                        $this->checkArraySize($count);
                    }
                } catch (\RuntimeException $E) {
                    throw new \RuntimeException($E->getMessage() . ' (for ' . $key . ')', $E->getCode(), $E);
                }
            }
        }
    }

    /**
     * @return array<int, string>
     */
    public static function allProperties(): array
    {
        return [
            self::NAME,
            self::CITIES,
            self::DISTANCE,
            self::ELEVATION,
            self::ELEVATION_UP,
            self::ELEVATION_DOWN,
            self::GEOHASHES,
            self::ELEVATIONS_ORIGINAL,
            self::ELEVATIONS_CORRECTED,
            self::ELEVATIONS_SOURCE,
            self::ALTITUDE_BAROMETRIC,
            self::STARTPOINT,
            self::ENDPOINT,
            self::MIN,
            self::MAX,
            self::IN_ROUTENET,
            self::LOCK,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function properties(): array
    {
        return self::allProperties();
    }

    /**
     * Is the property an array?
     */
    public function isArray(string $key): bool
    {
        return match ($key) {
            self::ELEVATIONS_ORIGINAL, self::ELEVATIONS_CORRECTED, self::GEOHASHES => true,
            default => false,
        };
    }

    /**
     * Can be null?
     */
    protected function canBeNull(string $key): bool
    {
        return match ($key) {
            self::ELEVATIONS_ORIGINAL, self::ELEVATIONS_CORRECTED, self::ALTITUDE_BAROMETRIC, self::GEOHASHES, self::STARTPOINT, self::ENDPOINT, self::MIN, self::MAX => true,
            default => false,
        };
    }

    /**
     * Number of points
     */
    public function num(): int
    {
        return $this->numberOfPoints;
    }

    /**
     * Value at
     *
     * Remark: This method may throw index offsets.
     */
    public function at(int $index, string $key): mixed
    {
        return $this->Data[$key][$index];
    }

    public function name(): string
    {
        return $this->Data[self::NAME];
    }

    public function elevation(): int
    {
        return (int) $this->Data[self::ELEVATION];
    }

    public function elevationUp(): int
    {
        return (int) $this->Data[self::ELEVATION_UP];
    }

    public function elevationDown(): int
    {
        return (int) $this->Data[self::ELEVATION_DOWN];
    }

    /**
     * Has position data?
     */
    public function hasPositionData(): bool
    {
        return $this->has(self::GEOHASHES);
    }

    /**
     * Has geohash data?
     */
    public function hasGeohashes(): bool
    {
        return $this->has(self::GEOHASHES);
    }

    /**
     * Original elevations
     * @return array<int, float|int|numeric-string|null>
     */
    public function elevationsOriginal(): array
    {
        return $this->Data[self::ELEVATIONS_ORIGINAL];
    }

    /**
     * Corrected elevations
     * @return array<int, float|int|numeric-string|null>
     */
    public function elevationsCorrected(): array
    {
        return $this->Data[self::ELEVATIONS_CORRECTED];
    }

    /**
     * Strategy name of elevation correction
     */
    public function elevationsSource(): string
    {
        return $this->Data[self::ELEVATIONS_SOURCE];
    }

    /**
     * Barometric device
     */
    public function altitudeBarometric(): string
    {
        return $this->Data[self::ALTITUDE_BAROMETRIC];
    }

    /**
     * Elevations array (corrected or original)
     * @return array<int, float|int|numeric-string|null>
     */
    public function elevations(): array
    {
        if ($this->hasCorrectedElevations()) {
            return $this->elevationsCorrected();
        }

        if ($this->hasOriginalElevations()) {
            return $this->elevationsOriginal();
        }

        return [];
    }

    public function hasElevations(): bool
    {
        return $this->hasOriginalElevations() || $this->hasCorrectedElevations();
    }

    public function hasOriginalElevations(): bool
    {
        return isset($this->Data[self::ELEVATIONS_ORIGINAL]) && ! empty($this->Data[self::ELEVATIONS_ORIGINAL]);
    }

    public function hasCorrectedElevations(): bool
    {
        return isset($this->Data[self::ELEVATIONS_CORRECTED]) && ! empty($this->Data[self::ELEVATIONS_CORRECTED]);
    }

    /**
     * Calculate distance between two coordinates
     */
    public static function gpsDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $rad1 = deg2rad($lat1);
        $rad2 = deg2rad($lat2);
        $dist = sin($rad1) * sin($rad2) + cos($rad1) * cos($rad2) * cos(deg2rad($lon1 - $lon2));
        $dist = acos($dist);
        $dist = rad2deg($dist);

        $miles = $dist * 60 * 1.1515;

        if (is_nan($miles)) {
            return 0;
        }

        return $miles * 1.609344;
    }
}
