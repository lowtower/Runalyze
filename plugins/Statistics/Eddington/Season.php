<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Eddington;

use DateTimeInterface;

/**
 * Twelve months that start in a month chosen by the athlete.
 */
final readonly class Season
{
    public const int DEFAULT_FIRST_MONTH = 10;

    private function __construct(
        public int $firstYear,
        private int $firstMonth
    ) {}

    public static function containing(DateTimeInterface $date, int $firstMonth): self
    {
        $year = (int) $date->format('Y');

        return new self((int) $date->format('n') < $firstMonth ? $year - 1 : $year, $firstMonth);
    }

    public function label(): string
    {
        return $this->firstMonth === 1
            ? (string) $this->firstYear
            : sprintf('%d/%02d', $this->firstYear, ($this->firstYear + 1) % 100);
    }
}
