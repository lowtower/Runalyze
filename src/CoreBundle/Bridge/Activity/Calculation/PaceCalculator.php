<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Calculation\Activity\PaceSmoother;
use Runalyze\Model\Trackdata\Entity;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

class PaceCalculator
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    public function calculateFor(Trackdata $trackData): void
    {
        $pace = null;

        if ($trackData->hasTime() && $trackData->hasDistance()) {
            $legacyTrackData = new Entity([
                Entity::TIME => $trackData->getTime(),
                Entity::DISTANCE => $trackData->getDistance(),
            ], $this->translator);

            $smoother = new PaceSmoother($legacyTrackData, true, $this->translator);
            $pace = $smoother->smooth(0.001, PaceSmoother::MODE_DISTANCE);
        }

        $trackData->setPace($pace);
    }
}
