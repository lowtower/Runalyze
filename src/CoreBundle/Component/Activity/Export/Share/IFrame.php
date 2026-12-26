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
}
