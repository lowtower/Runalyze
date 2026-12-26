<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

/**
 * Section of the training view
 *
 * @author Hannes Christiansen
 */
abstract class TrainingViewSectionTabbed extends TrainingViewSection
{
    /**
     * All tabbed rows
     * @var TrainingViewSectionRowAbstract[]
     */
    protected array $RowsTabbed = [];

    /**
     * All tabbed rows: Title
     * @var string[]
     */
    protected array $RowsTabbedTitle = [];

    /**
     * Append row
     */
    final protected function appendRowTabbed(TrainingViewSectionRowAbstract $Row, string $Title): void
    {
        $this->RowsTabbed[] = $Row;
        $this->RowsTabbedTitle[] = $Title;
    }

    /**
     * Data for the twig template `activity/training_view/section.html.twig`
     *
     * @return array<string, mixed> empty array if the section must not be displayed
     */
    public function templateData(): array
    {
        if (empty($this->Header) || ($this->RowsTabbed === [] && $this->Rows === [])) {
            return [];
        }

        return [
            'is_first' => $this->isFirst,
            'header' => $this->Header,
            'help_url' => $this->HelpUrl,
            'change_menu' => $this->changeMenu($this->cssId(), $this->RowsTabbedTitle, false),
            'container_id' => 'training-view-tabbed-' . $this->cssId(),
            'rows' => $this->tabbedRowsTemplateData(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tabbedRowsTemplateData(): array
    {
        $data = [];

        foreach ($this->RowsTabbed as $i => $Row) {
            $data[] = [
                'tab_id' => 'training-view-tabbed-' . $this->cssId() . '-' . $i,
                'hidden' => $i != 0,
                'data' => $Row->templateData(),
            ];
        }

        return $data;
    }

    /**
     * CSS-ID
     */
    abstract protected function cssId(): string;
}
