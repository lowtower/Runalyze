<?php

declare(strict_types=1);

/**
 * This file contains class::ActivityPlotMode
 * @package Runalyze\Parameter\Application
 */

namespace Runalyze\Parameter\Application;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Activity plot mode
 * @author Hannes Christiansen
 * @package Runalyze\Parameter\Application
 */
class ActivityPlotMode extends \Runalyze\Parameter\Select
{
    /**
     * All seperated
     */
    public const string SEPERATED = 'all';

    /**
     * Pace + Heart rate
     */
    public const string PACE_HR = 'pacepulse';

    /**
     * Pace + Heart rate + Elevation
     */
    public const string PACE_HR_ELEVATION = 'collection';

    private readonly TranslatorInterface $translator;

    /**
     * Construct
     */
    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(self::SEPERATED, [
            'options' => [
                self::SEPERATED => $this->translator->trans('all separated'),
                self::PACE_HR => $this->translator->trans('Pace / Heart rate'),
                self::PACE_HR_ELEVATION => $this->translator->trans('Pace / Heart rate / Elevation'),
            ],
        ]);
    }

    public function showSeperated(): bool
    {
        return $this->value() == self::SEPERATED;
    }

    /**
     * Show pace and heart rate
     */
    public function showPaceAndHR(): bool
    {
        return $this->value() == self::PACE_HR;
    }

    /**
     * Show pace and heart rate and elevation
     */
    public function showCollection(): bool
    {
        return $this->value() == self::PACE_HR_ELEVATION;
    }
}
