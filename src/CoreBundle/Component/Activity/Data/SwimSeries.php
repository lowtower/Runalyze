<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Data;

use Runalyze\Bundle\CoreBundle\Component\Activity\StrokeType;

final class SwimSeries extends AbstractData implements LoopableSeries
{
    public const string ACTIVITYID = 'activityid';

    public const string STROKE = 'stroke';

    public const string POOL_LENGTH = 'pool_length';

    public const string STROKETYPE = 'stroketype';

    public const string SWOLF = 'swolf';

    public const string SWOLFCYCLES = 'swolfcycles';

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data = [])
    {
        parent::__construct($data);
        $this->checkArraySizes();
    }

    /**
     * @param array<string, mixed> $row stored values, which may be incomplete or invalid
     */
    public static function fromDatabase(array $row): self
    {
        $row = StoredSeries::withNumericValues($row, [self::STROKE, self::STROKETYPE]);

        if (is_array($row[self::STROKETYPE])) {
            $row[self::STROKETYPE] = array_map(
                static fn (int|float|null $type): int => (StrokeType::tryFrom(is_int($type) ? $type : 0) ?? StrokeType::Freestyle)->value,
                $row[self::STROKETYPE]
            );
        }

        return new self(StoredSeries::withEqualSizes($row, [self::STROKE, self::STROKETYPE]));
    }

    /**
     * @return array<int, string>
     */
    public static function allProperties(): array
    {
        return [
            self::ACTIVITYID,
            self::STROKE,
            self::STROKETYPE,
            self::SWOLF,
            self::SWOLFCYCLES,
            self::POOL_LENGTH,
        ];
    }

    protected function canBeNull(string $key): bool
    {
        return match ($key) {
            self::STROKE, self::STROKETYPE, self::SWOLF, self::SWOLFCYCLES => true,
            default => false,
        };
    }

    public function isArray(string $key): bool
    {
        return $key !== self::ACTIVITYID && $key !== self::POOL_LENGTH;
    }

    /**
     * @return array<int, string>
     */
    public function properties(): array
    {
        return self::allProperties();
    }

    public function at(int $index, string $key): mixed
    {
        return $this->Data[$key][$index];
    }

    /**
     * @return array<int, float|int|numeric-string|null>
     */
    public function stroke(): array
    {
        return $this->Data[self::STROKE];
    }

    /**
     * @return array<int, float|int|numeric-string|null>
     */
    public function stroketype(): array
    {
        return $this->Data[self::STROKETYPE];
    }

    /**
     * @return int [cm]
     */
    public function poollength(): int
    {
        return (int) $this->Data[self::POOL_LENGTH];
    }

    /*
     * Calculate Distance based on pool length
     * Fills a array like [0.025,0.05,0.075,0.75,0.1 ...]
     */
    public function fillDistanceArray(TrackSeries $trackdata): void
    {
        if ($this->poollength() && ! $trackdata->has(TrackSeries::DISTANCE) && $this->num() === $trackdata->num()) {
            $length = $this->poollength();

            $distance = null;
            if ($this->stroketype() && $this->num() === count($this->stroketype())) {
                // #TSC: optimize for GARMINs: if we have 0 strokes for one lane, distance must be 0 for this lane; because it's a erholung/"length_type=0=idle" lane
                $d = 0;
                foreach ($this->stroketype() as &$strtype) {
                    // only add pool-length if stroke-type is not pause are done in this lane
                    $d += $strtype != StrokeType::Break->value ? $length : null;
                    $distance[] = $d;
                }
            } else {
                // if we have no strokes, fill the array as before; every lane = pool-length
                $distance = range($length, $this->num() * $length, $length);
            }

            // from meter to kilometer
            $distance = array_map(fn ($v): int|float => $v / 100000, $distance);
            $trackdata->set(TrackSeries::DISTANCE, $distance);
            $trackdata->calculatePaceArray();
        }
    }

    /*
     * Create swolf array
     * http://marathonswimmers.org/blog/2012/05/stroke-count-games/
     */
    public function fillSwolfArray(TrackSeries $trackdata): void
    {
        if ($this->stroke() && $trackdata->has(TrackSeries::TIME) && $this->num() === $trackdata->num()) {
            $TrackLoop = new TrackSeriesLoop($trackdata);
            $Loop = new SwimSeriesLoop($this);

            $max = $Loop->num();
            $swolf = [];
            $swolfcycles = [];

            for ($i = 1; $i <= $max; ++$i) {
                $duration = $TrackLoop->difference(TrackSeries::TIME);

                // #TSC if we have no stroke for this lane we cant calulate SWOLF
                if ($Loop->stroke() > 0) {
                    $swolf[] = $duration + $Loop->stroke();
                    $swolfcycles[] = $duration + $Loop->stroke() / 2;
                } else {
                    $swolf[] = null;
                    $swolfcycles[] = null;
                }

                $Loop->nextStep();
                $TrackLoop->nextStep();
            }

            $this->set(self::SWOLF, $swolf);
            $this->set(self::SWOLFCYCLES, $swolfcycles);
        }
    }
}
