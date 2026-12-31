<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Section;

use Twig\Markup;

/**
 * Row of the training view (fullwidth)
 *
 * @author Hannes Christiansen
 */
abstract class TrainingViewSectionRowFullwidth extends TrainingViewSectionRowAbstract
{
    protected ?Markup $Map = null;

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
            'map' => $this->Map,
        ];
    }
}
