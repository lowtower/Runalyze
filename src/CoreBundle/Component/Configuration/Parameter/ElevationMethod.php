<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

use Runalyze\Parameter\Select;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Elevation method
 * @author Hannes Christiansen
 */
class ElevationMethod extends Select
{
    /**
     * None
     */
    public const string NONE = 'none';

    /**
     * Threshold
     */
    public const string THRESHOLD = 'treshold';

    /**
     * Douglas-Peucker
     */
    public const string DOUGLAS_PEUCKER = 'douglas-peucker';

    /**
     * Reumann-Witkam
     */
    public const string REUMANN_WITKAM = 'reumann-witkamm';

    public function __construct(TranslatorInterface $translator)
    {
        parent::__construct(self::THRESHOLD, [
            'options' => [
                self::NONE => $translator->trans('no smoothing'),
                self::THRESHOLD => $translator->trans('Threshold method'),
                self::DOUGLAS_PEUCKER => $translator->trans('Douglas-Peucker-Algorithm'),
                self::REUMANN_WITKAM => $translator->trans('Reumann-Witkam'),
            ],
        ]);
    }

    public function usesNone(): bool
    {
        return $this->value() == self::NONE;
    }

    /**
     * Uses: Threshold
     */
    public function usesThreshold(): bool
    {
        return $this->value() == self::THRESHOLD;
    }

    /**
     * Uses: Douglas-Peucker
     */
    public function usesDouglasPeucker(): bool
    {
        return $this->value() == self::DOUGLAS_PEUCKER;
    }

    /**
     * Uses: Reumann-Witkam
     */
    public function usesReumannWitkam(): bool
    {
        return $this->value() == self::REUMANN_WITKAM;
    }
}
