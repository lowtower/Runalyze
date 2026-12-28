<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Section;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\TrainingView\Box\BoxedValue;
use App\Component\Chart\Activity\ActivityChart;

/**
 * Row of the training view
 *
 * @author Hannes Christiansen
 */
abstract class TrainingViewSectionRow extends TrainingViewSectionRowAbstract
{
    protected ?ActivityChart $Plot = null;

    /**
     * Boxed values
     * @var BoxedValue[]
     */
    protected array $BoxedValues = [];

    /**
     * Additional table (template data)
     * @var array<string, mixed>|null
     */
    protected ?array $TableData = null;

    /**
     * @var list<RowMessage>
     */
    protected array $HeaderMessages = [];

    /**
     * @var list<RowMessage>
     */
    protected array $FooterMessages = [];

    /**
     * Long tables scroll next to the plot, unless the user wants to see complete sections.
     */
    protected bool $hasLongTable = false;

    public function __construct(ActivityPresentationContext $Context)
    {
        parent::__construct($Context);

        $this->setPlot();
    }

    abstract protected function setPlot(): void;

    /**
     * Data for the twig template `activity/training_view/row.html.twig`
     *
     * @return array<string, mixed>
     */
    final public function templateData(): array
    {
        return [
            'kind' => 'row',
            'info' => $this->infoTemplateData(),
            'plot' => $this->plotTemplateData(),
        ];
    }

    /**
     * Info part, i.e. boxed values and additional content
     *
     * @return array<string, mixed>
     */
    protected function infoTemplateData(): array
    {
        return [
            'scrolls' => $this->hasLongTable && ! $this->Context->activityPlotSettings()->showSectionsFullheight(),
            'boxed_values' => $this->boxedValuesTemplateData(),
            'header_messages' => $this->HeaderMessages,
            'table' => $this->TableData,
            'footer_messages' => $this->FooterMessages,
        ];
    }

    /**
     * Plot part, can be overridden to show other content than a single plot
     *
     * @return array<string, mixed>
     */
    protected function plotTemplateData(): array
    {
        if (! $this->Plot instanceof ActivityChart) {
            return [
                'kind' => 'plot',
                'plot' => null,
            ];
        }

        return [
            'kind' => 'plot',
            'plot' => $this->Plot->templateData(),
        ];
    }

    /**
     * Template data of the boxed values
     *
     * @return array<int, array<string, mixed>>
     */
    private function boxedValuesTemplateData(): array
    {
        $data = [];

        foreach ($this->BoxedValues as $Value) {
            $data[] = $Value->templateData();
        }

        return $data;
    }
}
