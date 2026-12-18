<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

use Runalyze\Parameter\Select;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Weight Unit
 * @author Hannes Christiansen & Michael Pohl
 */
class WeightUnit extends Select
{
    /**
     * KG
     */
    public const string KG = 'kg';

    /**
     * Pound
     */
    public const string POUNDS = 'lbs';

    /**
     * Stone
     */
    public const string STONES = 'st';

    public function __construct(
        TranslatorInterface $translator,
        string $default = self::KG
    ) {
        parent::__construct($default, [
            'options' => [
                self::KG => $translator->trans('kilograms'),
                self::POUNDS => $translator->trans('pounds'),
                self::STONES => $translator->trans('stones'),
            ],
        ]);
    }

    /**
     * Is kg?
     */
    public function isKG(): bool
    {
        return $this->value() == self::KG;
    }

    /**
     * Is pounds?
     */
    public function isPounds(): bool
    {
        return $this->value() == self::POUNDS;
    }

    /**
     * Is stones?
     */
    public function isStones(): bool
    {
        return $this->value() == self::STONES;
    }

    public function unit(): string
    {
        return $this->valueAsString();
    }
}
