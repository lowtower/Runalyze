<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Race result dataview
 * @author Hannes Christiansen
 * @author Michael pohl
 */
final readonly class RaceResultDataview
{
    public function __construct(
        private RaceResultDetails $RaceResult
    ) {}

    public function officialTime(): Duration
    {
        return new Duration($this->RaceResult->officialTime);
    }

    /**
     * Total place with "of" age group overall
     */
    public function placementTotalWithParticipants(): string
    {
        return $this->placementWithParticipants(
            (int) $this->RaceResult->placeTotal,
            (int) $this->RaceResult->participantsTotal
        );
    }

    /**
     * Ageclass place with "of" age group participants
     */
    public function placementAgeClassWithParticipants(): string
    {
        return $this->placementWithParticipants(
            (int) $this->RaceResult->placeAgeclass,
            (int) $this->RaceResult->participantsAgeclass
        );
    }

    /**
     * Gender place with "of" age group gender
     */
    public function placementGenderWithParticipants(): string
    {
        return $this->placementWithParticipants(
            (int) $this->RaceResult->placeGender,
            (int) $this->RaceResult->participantsGender
        );
    }

    /**
     * @param string $participantsLabel must contain "%u" for the number of participants
     * @return array{place: string, tooltip: string}|null
     */
    public static function placement(TranslatorInterface $translator, ?int $place, ?int $participants, string $participantsLabel): ?array
    {
        if ($place === null) {
            return null;
        }

        return [
            'place' => $place . '.',
            'tooltip' => $participants === null || $participants === 0
                ? ''
                : sprintf($participantsLabel, $participants) . ' ' . sprintf($translator->trans('(first %u%%)'), 100 * $place / $participants),
        ];
    }

    /**
     * Place with "of" for total number of participants
     */
    private function placementWithParticipants(int $place, int $participants): string
    {
        return sprintf('%u. of %u', $place, $participants);
    }
}
