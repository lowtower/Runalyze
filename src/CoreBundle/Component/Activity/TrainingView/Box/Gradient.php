<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Helper;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for gradient
 *
 * @author Hannes Christiansen
 */
class Gradient extends AbstractBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        parent::__construct(
            Helper::Unknown(substr($Context->dataview()->gradientInPercent(), 0, -11), '-'),
            '&#37;',
            $translator->trans('avg.') . ' ' . $translator->trans('Gradient')
        );
    }
}
