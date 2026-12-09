<?php

/**
 * This file contains class::Dataview
 * @package Runalyze\View\RaceResult\Dataview
 */

namespace Runalyze\View\RaceResult;

use Runalyze\Activity\Distance;
use Runalyze\Activity\Duration;
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;
use Runalyze\Configuration;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Race result dataview
 * @author Hannes Christiansen
 * @author Michael pohl
 * @package Runalyze\View\RaceResult\Dataview
 */
class Dataview
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        protected \Runalyze\Model\RaceResult\Entity $RaceResult,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    /**
     * Get official distance
     * @param null|int $decimals can be null to load default decimals from config
     */
    public function officialDistance(?int $decimals = null, bool $isTrack = false): string
    {
        $decimals ??= Configuration::ActivityView($this->translator)->decimals();

        if ($this->RaceResult->officialDistance() > 0) {
            if ($isTrack) {
                return new Distance($this->RaceResult->officialDistance(), translator: $this->translator)->stringMeter();
            }

            return Distance::format($this->RaceResult->officialDistance(), true, $decimals);
        }

        return '';
    }

    /**
     * Official Duration
     */
    public function officialTime(): \Runalyze\Activity\Duration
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
     * @param string $unknownString string to display if place is unknown
     */
    protected function placementWithParticipants(?int $place, ?int $participants, string $unknownString = '-'): string
    {
        if ($place === null) {
            return $unknownString;
        }

        if ($participants === null) {
            return $place . '.';
        }

        return sprintf('%u. of %u', $place, $participants);
    }
}
