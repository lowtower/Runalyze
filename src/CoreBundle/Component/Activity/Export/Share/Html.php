<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share;

/**
 * Exporter for: Html
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 */
class Html extends AbstractSnippetSharer
{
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
