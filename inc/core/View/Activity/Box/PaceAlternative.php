<?php

/**
 * This file contains class::PaceAlternative
 * @package Runalyze\View\Activity\Box
 */

namespace Runalyze\View\Activity\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Configuration;
use Runalyze\Metrics\Velocity\Unit\SecondsPerKilometer;
use Runalyze\Metrics\Velocity\Unit\SecondsPerMile;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for pace alternative (instead of speed, if pace is already in a decimal unit)
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Box
 */
class PaceAlternative extends AbstractBox
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ActivityPresentationContext $Context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $unit = ($Context->configuration()?->getGeneral()->getDistanceUnitSystem() ?? Configuration::General($this->translator)->distanceUnitSystem())->isImperial()
            ? new SecondsPerMile()
            : new SecondsPerKilometer();
        $formatter = new PaceFormatter($unit);

        parent::__construct(
            $formatter->value($Context->dataview()->paceInSecondsPerKilometer()),
            $formatter->appendix(),
            $this->translator->trans('avg.') . ' ' . $this->translator->trans('Pace')
        );
    }
}
