<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;

/**
 * Row of the training view
 *
 * @author Hannes Christiansen
 */
abstract class TrainingViewSectionRowAbstract
{
    public function __construct(
        protected ActivityPresentationContext $Context
    ) {
        $this->setContent();
    }

    abstract protected function setContent(): void;

    /**
     * Data for the twig template `activity/training_view/row.html.twig`
     *
     * @return array<string, mixed>
     */
    abstract public function templateData(): array;
}
