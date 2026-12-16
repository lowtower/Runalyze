<?php

declare(strict_types=1);

/**
 * This file contains class::TotalCadence
 * @package Runalyze\View\Activity\Box
 */

namespace Runalyze\View\Activity\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Profile\Sport\SportProfile;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for total cadence
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Box
 */
class TotalCadence extends AbstractBox
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ActivityPresentationContext $Context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $TotalCadence = $Context->dataview()
            ->cadence();
        $value = round($TotalCadence->value() * ($Context->activity()->duration() / 60));
        if ($Context->sport()->getInternalProfileEnum() === SportProfile::RUNNING) {
            $label = $this->translator->trans('Number of steps');
        } else {
            $label = $this->translator->trans('Total cadence');
        }

        parent::__construct(
            \Helper::Unknown($value, '-'),
            '',
            $label
        );
    }
}
