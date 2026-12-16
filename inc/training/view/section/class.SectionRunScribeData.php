<?php

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

class SectionRunScribeData extends TrainingViewSectionTabbedPlot
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?ActivityPresentationContext $Context = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context, $this->translator);
    }

    protected function setHeaderAndRows()
    {
        $this->Header = 'RunScribe <a target="_blank" href="https://runscribe.com/metrics/"><i class="fa far fa-question-circle"></i></a>';

        $this->appendRowTabbedPlot(new SectionRunScribeDataRow($this->Context, $this->translator));
    }

    protected function hasRequiredData(): bool
    {
        return $this->Context->hasTrackdata() && $this->Context->trackdata()
            ->hasRunScribeData();
    }

    protected function cssId(): string
    {
        return 'runscribe';
    }
}
