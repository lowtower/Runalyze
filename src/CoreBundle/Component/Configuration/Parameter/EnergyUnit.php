<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

use Runalyze\Metrics\Energy\Unit\Kilojoules;
use Runalyze\Parameter\Select;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Energy Unit
 * @author Hannes Christiansen
 * @author Michael Pohl
 */
class EnergyUnit extends Select
{
    /**
     * Kilocalories
     */
    public const string KCAL = 'kcal';

    /**
     * Kilojoule
     */
    public const string KJ = 'kJ';

    public function __construct(
        TranslatorInterface $translator,
        string $default = self::KCAL
    ) {
        parent::__construct($default, [
            'options' => [
                self::KCAL => $translator->trans('Kilocalories'),
                self::KJ => $translator->trans('Kilojoules'),
            ],
        ]);
    }

    /**
     * Is kilocalories?
     */
    public function isKCAL(): bool
    {
        return $this->value() == self::KCAL;
    }

    /**
     * Is kilojoules?
     */
    public function isKJ(): bool
    {
        return $this->value() == self::KJ;
    }

    public function unit(): string
    {
        return $this->valueAsString();
    }

    public function factorFromKcalToUnit(): float
    {
        if ($this->isKJ()) {
            return new Kilojoules()->getFactorFromBaseUnit();
        }

        return 1.0;
    }
}
