<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

use Runalyze\Parameter\Select;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Activity plot mode
 * @author Hannes Christiansen
 */
class ActivityPlotMode extends Select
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

    public function __construct(TranslatorInterface $translator)
    {
        parent::__construct(self::SEPERATED, [
            'options' => [
                self::SEPERATED => $translator->trans('all separated'),
                self::PACE_HR => $translator->trans('Pace / Heart rate'),
                self::PACE_HR_ELEVATION => $translator->trans('Pace / Heart rate / Elevation'),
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
