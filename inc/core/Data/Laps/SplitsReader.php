<?php

/**
 * This file contains class::SplitsReader
 * @package Runalyze\Data\Laps
 */

namespace Runalyze\Data\Laps;

use Runalyze\Model\Activity\Splits;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Read laps from splits object
 *
 * @author Hannes Christiansen
 * @package Runalyze\Data\Laps
 */
class SplitsReader
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        protected Laps $Laps,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    public function readFrom(Splits\Entity $Splits): void
    {
        foreach ($Splits->asArray() as $Split) {
            $this->Laps->add(new Lap(
                $Split->time(),
                $Split->distance(),
                $Split->getIntensity(),
                $this->translator,
                settings: $this->Laps->viewSettings()
            ));
        }
    }
}
