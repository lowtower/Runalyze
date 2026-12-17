<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share;

/**
 * Exporter for: IFrame
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 */
class IFrame extends AbstractSnippetSharer
{
    public const int DEFAULT_WIDTH = 500;

    public const int DEFAULT_HEIGHT = 500;

    public function enum(): int
    {
        return Types::IFRAME;
    }

    public function isPossible(): bool
    {
        return $this->Context->activity()
            ->isPublic();
    }

    public function name(): string
    {
        return $this->translator->trans('Widget');
    }

    /**
     * Get HTML code for snippet
     */
    public function codeSnippet(string $activityUrl, int $width, int $height): string
    {
        return '<iframe style="padding:0;margin:0 auto;display:block;max-width:100%;" src="' . htmlspecialchars($activityUrl) . '?mode=iframe&amp;utm_medium=referral&amp;utm_source=iframe" width="' . $width . '" height="' . $height . '"></iframe>';
    }
}
