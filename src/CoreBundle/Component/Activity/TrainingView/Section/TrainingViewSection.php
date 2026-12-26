<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;

/**
 * Section of the training view
 *
 * @author Hannes Christiansen
 */
abstract class TrainingViewSection
{
    /**
     * Header
     */
    protected string $Header = '';

    /**
     * Glossary entry or external page that explains the section
     */
    protected string $HelpUrl = '';

    /**
     * All rows
     * @var TrainingViewSectionRowAbstract[]
     */
    protected array $Rows = [];

    /**
     * Is first?
     */
    protected bool $isFirst = false;

    public function __construct(
        protected ActivityPresentationContext $Context
    ) {
        if ($this->hasRequiredData()) {
            $this->setHeaderAndRows();
        }
    }

    abstract protected function setHeaderAndRows(): void;

    /**
     * Has the training all required data?
     */
    abstract protected function hasRequiredData(): bool;

    final protected function appendRow(TrainingViewSectionRowAbstract $Row): void
    {
        $this->Rows[] = $Row;
    }

    final public function setAsFirst(): void
    {
        $this->isFirst = true;
    }

    /**
     * Is this section empty?
     */
    final public function isEmpty(): bool
    {
        return empty($this->Header) || $this->Rows === [];
    }

    /**
     * Data for the twig template `activity/training_view/section.html.twig`
     *
     * @return array<string, mixed> empty array if the section must not be displayed
     */
    public function templateData(): array
    {
        if ($this->isEmpty()) {
            return [];
        }

        return [
            'is_first' => $this->isFirst,
            'header' => $this->Header,
            'help_url' => $this->HelpUrl,
            'change_menu' => null,
            'container_id' => '',
            'rows' => $this->rowsTemplateData($this->Rows),
        ];
    }

    /**
     * @param array<int|string, string> $titles titles of the tabs by the suffix of their ids
     *
     * @return array{target: string, titles: array<int|string, string>, show_all: bool}|null null if there is nothing to select
     */
    final protected function changeMenu(string $cssId, array $titles, bool $showAll): ?array
    {
        return count($titles) <= 1 ? null : [
            'target' => 'training-view-tabbed-' . $cssId,
            'titles' => $titles,
            'show_all' => $showAll,
        ];
    }

    /**
     * @param TrainingViewSectionRowAbstract[] $rows
     *
     * @return array<int, array<string, mixed>>
     */
    protected function rowsTemplateData(array $rows): array
    {
        $data = [];

        foreach ($rows as $Row) {
            $data[] = [
                'tab_id' => '',
                'hidden' => false,
                'data' => $Row->templateData(),
            ];
        }

        return $data;
    }
}
