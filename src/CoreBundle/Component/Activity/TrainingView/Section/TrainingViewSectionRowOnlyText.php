<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box\BoxedValue;

/**
 * Row of the training view: only text
 *
 * @author Hannes Christiansen
 */
abstract class TrainingViewSectionRowOnlyText extends TrainingViewSectionRowAbstract
{
    /**
     * Boxed values
     * @var BoxedValue[]
     */
    protected array $BoxedValues = [];

    protected string $ContentRight = '';

    protected string $ContentLeft = '';

    /**
     * Data for the twig template `activity/training_view/row.html.twig`
     *
     * @return array<string, mixed>
     */
    final public function templateData(): array
    {
        return [
            'kind' => 'only_text',
            'content_left' => $this->ContentLeft,
            'content_right' => $this->ContentRight,
        ];
    }
}
