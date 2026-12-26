<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Data;

use Runalyze\Bundle\CoreBundle\Component\Map\GeohashLine;

final class RouteSeries extends AbstractData implements LoopableSeries
{
    public const string NAME = 'name';

    public const string CITIES = 'cities';

    public const string DISTANCE = 'distance';

    public const string ELEVATION = 'elevation';

    public const string ELEVATION_UP = 'elevation_up';

    public const string ELEVATION_DOWN = 'elevation_down';

    public const string GEOHASHES = 'geohashes';

    public const string ELEVATIONS_ORIGINAL = 'elevations_original';

    public const string ELEVATIONS_CORRECTED = 'elevations_corrected';

    public const string ELEVATIONS_SOURCE = 'elevations_source';

    public const string ALTITUDE_BAROMETRIC = 'altitude_barometric';

    /**
     * startpoint in geohash
     */
    public const string STARTPOINT = 'startpoint';

    /**
     * endpoint in geohash
     */
    public const string ENDPOINT = 'endpoint';

    /**
     * minimal longitude & latitude in geohash
     */
    public const string MIN = 'min';

    /**
     * maximal longitude & latitude in geohash
     */
    public const string MAX = 'max';

    public const string IN_ROUTENET = 'in_routenet';

    public const string LOCK = 'lock';

    #[\Override]
    protected bool $checkArraySizes = true;

    /**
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

    public function isArray(string $key): bool
    {
        return match ($key) {
            self::ELEVATIONS_ORIGINAL, self::ELEVATIONS_CORRECTED, self::GEOHASHES => true,
            default => false,
        };
    }

    protected function canBeNull(string $key): bool
    {
        return match ($key) {
            self::ELEVATIONS_ORIGINAL, self::ELEVATIONS_CORRECTED, self::ALTITUDE_BAROMETRIC, self::GEOHASHES, self::STARTPOINT, self::ENDPOINT, self::MIN, self::MAX => true,
            default => false,
        };
    }

    public function at(int $index, string $key): mixed
    {
        return $this->Data[$key][$index];
    }

    public function name(): string
    {
        return (string) $this->Data[self::NAME];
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

    public function hasPositionData(): bool
    {
        return $this->has(self::GEOHASHES);
    }

    public function hasGeohashes(): bool
    {
        return $this->has(self::GEOHASHES);
    }

    /**
     * @return array<int, float|int|numeric-string|null>
     */
    public function elevationsOriginal(): array
    {
        return $this->Data[self::ELEVATIONS_ORIGINAL];
    }

    /**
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
        return (string) $this->Data[self::ELEVATIONS_SOURCE];
    }

    public function altitudeBarometric(): string
    {
        return (string) $this->Data[self::ALTITUDE_BAROMETRIC];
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
}
