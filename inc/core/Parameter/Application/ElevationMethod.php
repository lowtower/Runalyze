<?php

declare(strict_types=1);

/**
 * This file contains class::ElevationMethod
 * @package Runalyze\Parameter\Application
 */

namespace Runalyze\Parameter\Application;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Elevation method
 * @author Hannes Christiansen
 * @package Runalyze\Parameter\Application
 */
class ElevationMethod extends \Runalyze\Parameter\Select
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

    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(self::THRESHOLD, [
            'options' => [
                self::NONE => $this->translator->trans('no smoothing'),
                self::THRESHOLD => $this->translator->trans('Threshold method'),
                self::DOUGLAS_PEUCKER => $this->translator->trans('Douglas-Peucker-Algorithm'),
                self::REUMANN_WITKAM => $this->translator->trans('Reumann-Witkam'),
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
