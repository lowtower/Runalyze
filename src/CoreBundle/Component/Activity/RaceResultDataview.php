<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;
use Runalyze\Model\RaceResult\Entity as RaceResult;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Race result dataview
 * @author Hannes Christiansen
 * @author Michael pohl
 */
final readonly class RaceResultDataview
{
    public function __construct(
        private RaceResult $RaceResult,
        private TranslatorInterface $translator
    ) {}

    public function officialTime(): Duration
    {
        return new Duration($this->RaceResult->officialTime());
    }

    /**
     * Total place with tooltip "of x"
     */
    public function placementTotalWithTooltip(): string
    {
        return self::placementWithTooltip(
            $this->translator,
            (int) $this->RaceResult->placeTotal(),
            (int) $this->RaceResult->participantsTotal(),
            $this->translator->trans('of %u overall')
        );
    }

    /**
     * Ageclass place with tooltip "of x"
     */
    public function placementAgeClassWithTooltip(): string
    {
        return self::placementWithTooltip(
            $this->translator,
            (int) $this->RaceResult->placeAgeclass(),
            (int) $this->RaceResult->participantsAgeclass(),
            $this->translator->trans('of %u in your age group')
        );
    }

    /**
     * Gender place with tooltip "of x"
     */
    public function placementGenderWithTooltip(): string
    {
        return self::placementWithTooltip(
            $this->translator,
            (int) $this->RaceResult->placeGender(),
            (int) $this->RaceResult->participantsGender(),
            $this->translator->trans('of %u men/women')
        );
    }

    /**
     * Total place with "of" age group overall
     */
    public function placementTotalWithParticipants(): string
    {
        return $this->placementWithParticipants(
            (int) $this->RaceResult->placeTotal(),
            (int) $this->RaceResult->participantsTotal()
        );
    }

    /**
     * Ageclass place with "of" age group participants
     */
    public function placementAgeClassWithParticipants(): string
    {
        return $this->placementWithParticipants(
            (int) $this->RaceResult->placeAgeclass(),
            (int) $this->RaceResult->participantsAgeclass()
        );
    }

    /**
     * Gender place with "of" age group gender
     */
    public function placementGenderWithParticipants(): string
    {
        return $this->placementWithParticipants(
            (int) $this->RaceResult->placeGender(),
            (int) $this->RaceResult->participantsGender()
        );
    }

    /**
     * Place with tooltip "of x"
     * @param string $sprintfString must contain "%u"
     */
    public static function placementWithTooltip(TranslatorInterface $translator, ?int $place, ?int $participants, string $sprintfString, string $unknownString = '-'): string
    {
        if ($place === null) {
            return $unknownString;
        }

        $placeString = $place . '.';

        if ($participants !== null && $participants !== 0) {
            $placeString = TooltipRenderer::wrap(
                $placeString,
                sprintf($sprintfString, $participants) . ' ' . sprintf($translator->trans('(first %u%%)'), 100 * $place / $participants),
                doubleEncode: false
            );
        }

        return $placeString;
    }

    /**
     * Place with "of" for total number of participants
     */
    private function placementWithParticipants(int $place, int $participants): string
    {
        return sprintf('%u. of %u', $place, $participants);
    }
}
