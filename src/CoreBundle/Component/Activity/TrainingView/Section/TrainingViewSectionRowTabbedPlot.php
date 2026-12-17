<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\ActivityChart;

/**
 * Row of the training view
 *
 * @author Hannes Christiansen
 */
abstract class TrainingViewSectionRowTabbedPlot extends TrainingViewSectionRow
{
    /**
     * @var array<string, string|ActivityChart|array<string, mixed>>
     */
    protected array $RightContent = [];

    /**
     * @var array<string, string>
     */
    protected array $RightContentTitle = [];

    protected string $TopContent = '';

    /**
     * CSS id
     */
    protected string $cssID = '';

    public function __construct(ActivityPresentationContext $Context)
    {
        parent::__construct($Context);

        $this->setRightContent();
    }

    final public function setCSSid(string $cssID): void
    {
        $this->cssID = $cssID;
    }

    final protected function setPlot(): void {}

    abstract protected function setRightContent(): void;

    /**
     * @param string|ActivityChart|array<string, mixed> $content html string, plot or template data (an optional 'template' key selects the twig template, defaults to activity/training_view/table.html.twig)
     */
    final protected function addRightContent(string $key, string $title, string|ActivityChart|array $content): void
    {
        $this->RightContent[$key] = $content;
        $this->RightContentTitle[$key] = $title;
    }

    /**
     * @return array<string, string>
     */
    final public function getLinks(): array
    {
        return $this->RightContentTitle;
    }

    /**
     * Plot part: tabbed right content
     *
     * @return array<string, mixed>
     */
    protected function plotTemplateData(): array
    {
        $tabs = [];

        foreach ($this->RightContent as $key => $Content) {
            if ($Content instanceof ActivityChart) {
                $tabs[] = [
                    'key' => (string) $key,
                    'html' => '',
                    'plot' => $Content->templateData(),
                    'table' => null,
                ];
            } elseif (is_array($Content)) {
                $tabs[] = [
                    'key' => (string) $key,
                    'html' => '',
                    'plot' => null,
                    'table' => $Content,
                ];
            } else {
                $tabs[] = [
                    'key' => (string) $key,
                    'html' => (string) $Content,
                    'plot' => null,
                    'table' => null,
                ];
            }
        }

        return [
            'kind' => 'tabbed_plot',
            'css_id' => $this->cssID,
            'top_content' => $this->TopContent,
            'tabs' => $tabs,
        ];
    }
}
