<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for RPE
 *
 * @author Michael Pohl
 * @author Hannes Christiansen
 */
class RPE extends AbstractBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        parent::__construct(
            (string) ($Context->dataview()->rpe(true) ?? '-'),
            '',
            $translator->trans('RPE'),
            '',
            'rpe'
        );
        $this->defineAsFloatingBlock('w50');
    }
}
