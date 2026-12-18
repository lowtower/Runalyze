<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

use Runalyze\Parameter\Select;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Heart rate unit
 * @author Hannes Christiansen
 */
class HeartRateUnit extends Select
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

    public function __construct(TranslatorInterface $translator)
    {
        parent::__construct(self::HRMAX, [
            'options' => [
                self::BPM => $translator->trans('absolute value'),
                self::HRMAX => $translator->trans('&#37; HRmax'),
                self::HRRESERVE => $translator->trans('&#37; HRreserve'),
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
