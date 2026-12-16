<?php

declare(strict_types=1);

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * This file contains class::TrainingViewSectionTabbedPlot
 * @package Runalyze\DataObjects\Training\View\Section
 */
/**
 * Section of the training view
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
abstract class TrainingViewSectionTabbedPlot extends TrainingViewSection
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?ActivityPresentationContext $Context = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context);
    }

    /**
     * All menus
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
            'change_menu' => $this->changeMenuLinks(),
            'container_id' => '',
            'rows' => $this->rowsTemplateData($this->Rows),
        ];
    }

    /**
     * @return string[]
     */
    private function changeMenuLinks(): array
    {
        if (count($this->Links) <= 1) {
            return [];
        }

        $links = [];
        $target = 'training-view-tabbed-' . $this->cssId();

        foreach ($this->Links as $key => $Title) {
            $links[] = '<a class="change" target="' . htmlspecialchars($target, ENT_QUOTES)
                . '" href="#' . htmlspecialchars($target . '-' . $key, ENT_QUOTES) . '">' . $Title . '</a>';
        }

        $links[] = '<a class="change" target="' . htmlspecialchars($target, ENT_QUOTES)
            . '" href="#' . htmlspecialchars($target, ENT_QUOTES) . '"><i class="fa fa-fw fa-bars"></i> ' . $this->translator->trans('All') . '</a>';

        return $links;
    }

    /**
     * CSS-ID
     */
    abstract protected function cssId(): string;
}
