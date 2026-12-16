<?php

/**
 * This file contains class::Html
 * @package Runalyze\Export\Share
 */

namespace Runalyze\Export\Share;

use Formular;
use FormularFieldset;
use FormularTextarea;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Exporter for: Html
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 * @package Runalyze\Export\Share
 */
class Html extends AbstractSnippetSharer
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?ActivityPresentationContext $context,
        ?string $publicActivityUrl = null,
        ?string $shareImageUrl = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($context, $publicActivityUrl, $shareImageUrl, $translator);
    }

    public function enum(): int
    {
        return Types::HTML;
    }

    public function isPossible(): bool
    {
        return true;
    }

    public function name(): string
    {
        return $this->translator->trans('HTML');
    }

    public function display(string $activityUrl, bool $isLocalhost): void
    {
        $Code = str_replace(["\r", "\n", "\t"], ['', '', ''], $this->codeSnippet($activityUrl, $isLocalhost));

        $CodeField = new FormularTextarea('code', $this->translator->trans('Code'), $Code);
        $CodeField->addCSSclass('fullwidth');
        $CodeField->addAttribute('rows', '8');

        $FieldsetCode = new FormularFieldset($this->translator->trans('HTML-Code'));
        $FieldsetCode->addField($CodeField);
        $FieldsetCode->addInfo($this->translator->trans('Add this code to your blog/website.'));

        $FieldsetPreview = new FormularFieldset($this->translator->trans('Preview'));
        $FieldsetPreview->addBlock($Code);

        if (! $this->Context->activity()->isPublic()) {
            $FieldsetPreview->addWarning($this->translator->trans('Your training is private: There is no link included.'));
        }

        $Formular = new Formular();
        $Formular->addFieldset($FieldsetCode);
        $Formular->addFieldset($FieldsetPreview);
        $Formular->setLayoutForFields(FormularFieldset::$LAYOUT_FIELD_W100);
        $Formular->display();
    }

    /**
     * Get HTML code for snippet
     */
    public function codeSnippet(string $activityUrl, bool $isLocalhost): string
    {
        $Date = $this->Context->dataview()
            ->date();
        $Time = $this->Context->dataview()
            ->duration()
            ->string();
        $Title = $this->Context->activity()
            ->distance() > 0 ? $this->Context->dataview()
            ->distance() . ' ' : '';
        $Title .= htmlspecialchars($this->Context->titleByTypeOrSport(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $Pace = $this->Context->activity()->distance() > 0 ? $this->formattedPace() : '';
        $Elev = $this->Context->activity()
            ->elevation() > 0 ? $this->Context->dataview()
            ->elevation()
            ->string() : '';
        $Heart = $this->Context->activity()
            ->hrAvg() > 0 ? $this->Context->dataview()
            ->hrAvg()
            ->string() : '';
        $Spans = '';

        if ($Time !== '') {
            $Spans .= '<span class="runalyze-emb-time">' . $Time . '</span>';
        }

        if ($Pace !== '') {
            $Spans .= '<span class="runalyze-emb-pace">' . $Pace . '</span>';
        }

        if ($Heart !== '') {
            $Spans .= '<span class="runalyze-emb-heart">' . $Heart . '</span>';
        }

        if ($Elev !== '') {
            $Spans .= '<span class="runalyze-emb-elev">' . $Elev . '</span>';
        }

        $UrlLink = ($isLocalhost || ! $this->Context->activity()->isPublic())
            ? ''
            : '<a href="' . htmlspecialchars($activityUrl) . '?utm_medium=referral&amp;utm_source=sharehtml" class="runalyze-emb-share">' . htmlspecialchars($activityUrl) . '</a>';

        return '<div class="runalyze-emb">
	<a href="https://runalyze.com/" class="runalyze-emb-runalyze">runalyze.com</a>
	<strong>' . $Title . '</strong> <small>' . $Date . '</small><br>
	<div class="runalyze-emb-infos">
		' . $Spans . '
	</div>
	' . $UrlLink . '
	<div class="runalyze-clear"></div>
</div>
<script src="https://runalyze.com/lib/embedded.js"></script>';
    }
}
