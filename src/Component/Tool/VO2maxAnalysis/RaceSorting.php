<?php

declare(strict_types=1);

namespace App\Component\Tool\VO2maxAnalysis;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum RaceSorting: string implements TranslatableInterface
{
    case Date = 'date';
    case Distance = 'distance';
    case Duration = 'duration';
    case Deviation = 'deviation';
    case Corrector = 'corrector';

    /**
     * @param list<RaceAnalysis> $races
     * @return list<RaceAnalysis>
     */
    public function sort(array $races, bool $ascending): array
    {
        usort($races, fn (RaceAnalysis $a, RaceAnalysis $b): int => $ascending
            ? $this->valueOf($a) <=> $this->valueOf($b)
            : $this->valueOf($b) <=> $this->valueOf($a));

        return $races;
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::Date => $translator->trans('Date', locale: $locale),
            self::Distance => $translator->trans('Distance', locale: $locale),
            self::Duration => $translator->trans('Time', locale: $locale),
            self::Deviation => $translator->trans('Deviation', locale: $locale),
            self::Corrector => $translator->trans('Corrector', locale: $locale),
        };
    }

    private function valueOf(RaceAnalysis $race): int|float|null
    {
        return match ($this) {
            self::Date => $race->getTimestamp(),
            self::Distance => $race->getDistanceInKilometers(),
            self::Duration => $race->getDurationInSeconds(),
            self::Deviation => $race->getShapeDeviation(),
            self::Corrector => $race->getCorrectionFactor(),
        };
    }
}
