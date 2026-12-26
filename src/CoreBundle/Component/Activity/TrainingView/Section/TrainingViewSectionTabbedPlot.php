<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Section of the training view
 *
 * @author Hannes Christiansen
 */
abstract class TrainingViewSectionTabbedPlot extends TrainingViewSection
{
    public function __construct(
        ActivityPresentationContext $Context,
        protected readonly TranslatorInterface $translator
    ) {
        parent::__construct($Context);
    }

    /**
     * @var array<string, string>
     */
    protected array $Links = [];

    /**
     * Append row
     */
    final protected function appendRowTabbedPlot(TrainingViewSectionRowTabbedPlot $Row): void
    {
        $this->Rows[] = $Row;
        $this->Links += $Row->getLinks();

        $Row->setCSSid($this->cssId());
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
            'change_menu' => $this->changeMenu($this->cssId(), $this->Links, true),
            'container_id' => '',
            'rows' => $this->rowsTemplateData($this->Rows),
        ];
    }

    /**
     * CSS-ID
     */
    abstract protected function cssId(): string;
}
