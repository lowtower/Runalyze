<?php

declare(strict_types=1);

/**
 * This file contains class::HeartRateUnit
 * @package Runalyze\Parameter\Application
 */

namespace Runalyze\Parameter\Application;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Heart rate unit
 * @author Hannes Christiansen
 * @package Runalyze\Parameter\Application
 */
class HeartRateUnit extends \Runalyze\Parameter\Select
{
    /**
     * BPM
     */
    public const string BPM = 'bpm';

    /**
     * % HRmax
     */
    public const string HRMAX = 'hfmax';

    /**
     * % HRreserve
     */
    public const string HRRESERVE = 'hfres';

    private readonly TranslatorInterface $translator;

    /**
     * Construct
     */
    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(self::HRMAX, [
            'options' => [
                self::BPM => $this->translator->trans('absolute value'),
                self::HRMAX => $this->translator->trans('&#37; HRmax'),
                self::HRRESERVE => $this->translator->trans('&#37; HRreserve'),
            ],
        ]);
    }

    /**
     * Is bpm?
     */
    public function isBPM(): bool
    {
        return $this->value() == self::BPM;
    }

    /**
     * Is HRmax?
     */
    public function isHRmax(): bool
    {
        return $this->value() == self::HRMAX;
    }

    /**
     * Is HRreserve?
     */
    public function isHRreserve(): bool
    {
        return $this->value() == self::HRRESERVE;
    }
}
