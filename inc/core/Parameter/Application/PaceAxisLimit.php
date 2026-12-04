<?php

declare(strict_types=1);

/**
 * This file contains class::PaceAxisLimit
 * @package Runalyze\System\Configuration\Value
 */

namespace Runalyze\Parameter\Application;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Pace axis limit
 * @author Hannes Christiansen
 * @package Runalyze\System\Configuration\Value
 */
abstract class PaceAxisLimit extends \Runalyze\Parameter\Select
{
    /**
     * Automatic
     * @var string
     */
    public const AUTO = '0';

    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(self::AUTO, [
            'options' => [
                0 => $this->translator->trans('automatic'),
                60 => '1:00/km',
                120 => '2:00/km',
                180 => '3:00/km',
                240 => '4:00/km',
                300 => '5:00/km',
                360 => '6:00/km',
                420 => '7:00/km',
                480 => '8:00/km',
                540 => '9:00/km',
                600 => '10:00/km',
                660 => '11:00/km',
                720 => '12:00/km',
                780 => '13:00/km',
                840 => '14:00/km',
                900 => '15:00/km',
            ],
        ]);
    }

    final public function automatic(): bool
    {
        return $this->value() == self::AUTO;
    }
}
