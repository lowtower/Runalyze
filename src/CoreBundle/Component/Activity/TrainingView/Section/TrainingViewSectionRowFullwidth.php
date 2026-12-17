<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

/**
 * Row of the training view (fullwidth)
 *
 * @author Hannes Christiansen
 */
abstract class TrainingViewSectionRowFullwidth extends TrainingViewSectionRowAbstract
{
    protected string $Content = '';

    protected string $id = '';

    /**
     * Data for the twig template `activity/training_view/row.html.twig`
     *
     * @return array<string, mixed>
     */
    final public function templateData(): array
    {
        return [
            'kind' => 'fullwidth',
            'id' => $this->id,
            'content' => $this->Content,
            'boxed_values' => $this->boxedValuesTemplateData(),
        ];
    }

    /**
     * Template data of the boxed values, can be overridden by rows that show
     * boxed values instead of a content string
     *
     * @return array<int, array<string, mixed>>
     */
    protected function boxedValuesTemplateData(): array
    {
        return [];
    }
}
