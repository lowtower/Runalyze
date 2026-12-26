<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\SignedDifference;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Bundle\CoreBundle\Entity\Sport;

final readonly class PaceFormatter
{
    public function __construct(
        private PaceUnit $unit
    ) {}

    public static function forSport(?Sport $sport): self
    {
        return new self($sport?->getSpeedUnit() ?? PaceUnit::KilometerPerHour);
    }

    public static function secondsPerKilometer(float $seconds, float $kilometers): int
    {
        return $kilometers > 0.0 ? (int) round($seconds / $kilometers) : 0;
    }

    public function isTimeFormat(): bool
    {
        return $this->unit->isTimeFormat();
    }

    public function format(float $secondsPerKilometer): string
    {
        return $this->value($secondsPerKilometer) . $this->appendix();
    }

    public function value(float $secondsPerKilometer): string
    {
        if ($this->isTimeFormat()) {
            return $secondsPerKilometer === 0.0
                ? '-:--'
                : Duration::format(round($this->unit->fromBaseUnit($secondsPerKilometer)));
        }

        return number_format($this->unit->fromBaseUnit($secondsPerKilometer), 1, ',', '');
    }

    public function appendix(): string
    {
        return ($this->isTimeFormat() ? '' : "\u{A0}") . $this->unit->getAppendix();
    }

    public function compare(int $pace, int $reference): ?SignedDifference
    {
        if ($pace === 0 || $reference === 0) {
            return null;
        }

        $difference = $reference - $pace;
        if (! $this->isTimeFormat() && $difference !== 0) {
            $difference = $pace * $reference / $difference;
        }

        $value = $difference === 0 && $this->isTimeFormat()
            ? '0:00' . $this->unit->getAppendix()
            : $this->format(abs($difference));

        return new SignedDifference($difference >= 0, ($difference >= 0 ? '+' : '-') . $value);
    }
}
