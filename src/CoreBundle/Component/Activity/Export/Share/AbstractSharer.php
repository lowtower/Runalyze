<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\AbstractExporter;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Create sharing links for given type
 *
 * @author Hannes Christiansen
 */
abstract class AbstractSharer extends AbstractExporter
{
    public function __construct(
        ActivityPresentationContext $context,
        protected readonly TranslatorInterface $translator,
        protected readonly ?string $publicActivityUrl = null,
        protected readonly ?string $shareImageUrl = null
    ) {
        parent::__construct($context);
    }

    abstract public function isExternalLink(): bool;

    abstract public function url(): string;

    abstract public function name(): string;

    final protected function text(): string
    {
        $Text = $this->translator->trans('I did sport: ');

        if ($this->Context->activity()->distance() > 0) {
            $Text .= $this->Context->dataview()
                ->distance() . ' ';
            $Text .= $this->Context->titleByTypeOrSport() . $this->translator->trans(' in ');
            $Text .= $this->Context->dataview()
                ->duration()
                ->string() . ' ';
            $Text .= '(' . $this->formattedPace() . ')';
        } else {
            $Text .= $this->Context->dataview()
                ->duration()
                ->string() . ' ';
            $Text .= $this->Context->titleByTypeOrSport();
        }

        if ($this->Context->activity()->title() !== '') {
            $Text .= ' - ' . $this->Context->activity()->title();
        }

        return strip_tags(str_replace(['&nbsp;', "\u{A0}"], '', $Text));
    }

    final protected function formattedPace(): string
    {
        return new PaceFormatter($this->Context->sport()->paceUnit)
            ->format($this->Context->dataview()->paceInSecondsPerKilometer());
    }

    final protected function externalLink(string $text = ''): string
    {
        if (empty($text)) {
            $text = $this->name();
        }

        return '<a href="' . $this->url() . '" target="_blank" style="display:block!important"><i class="fa ' . $this->iconClass() . '"></i> <strong>' . $text . '</strong></a>';
    }
}
