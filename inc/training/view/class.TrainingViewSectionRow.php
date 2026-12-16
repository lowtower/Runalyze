<?php

declare(strict_types=1);

/**
 * This file contains class::TrainingViewSectionRow
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\ActivityChart;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity\LegacyActivityViewSettings;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row of the training view
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
abstract class TrainingViewSectionRow extends TrainingViewSectionRowAbstract
{
    protected ?ActivityChart $Plot = null;

    /**
     * Boxed values
     * @var BoxedValue[]
     */
    protected $BoxedValues = [];

    /**
     * Additional code
     * @var string
     */
    protected $Code = '';

    /**
     * Additional table (template data)
     * @var array<string, mixed>|null
     */
    protected ?array $TableData = null;

    /**
     * Additional content
     * @var string
     */
    protected $Header = '';

    /**
     * Additional content
     * @var string
     */
    protected $Footer = '';

    /**
     * With shadow?
     * @var bool
     */
    protected $withShadow = false;

    /**
     * Disable scrolling and show full height
     * @var bool
     */
    protected $big = false;

    private readonly TranslatorInterface $translator;

    public function __construct(
        ?ActivityPresentationContext $Context = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context);

        $this->setPlot();
    }

    abstract protected function setPlot();

    /**
     * Data for the twig template `activity/training_view/row.html.twig`
     *
     * @return array<string, mixed>
     */
    final public function templateData(): array
    {
        if (($this->Context?->activityPlotSettings() ?? new LegacyActivityViewSettings($this->translator)->plotSettings())->showSectionsFullheight()) {
            $this->big = true;
            $this->withShadow = false;
        }

        return [
            'kind' => 'row',
            'with_shadow' => $this->withShadow,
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
            'class' => $this->big ? 'fullheight' : ($this->withShadow ? 'with-shadow' : ''),
            'boxed_values' => $this->boxedValuesTemplateData(),
            'header' => $this->Header,
            'table' => $this->TableData,
            'code' => $this->Code,
            'footer' => $this->Footer,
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
