<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share;

/**
 * Exporter for: code snippets
 *
 * @author Hannes Christiansen
 */
abstract class AbstractSnippetSharer extends AbstractSharer
{
    public const URL = 'activity/{id}/export/social/{enum}';

    public function iconClass(): string
    {
        return 'fa-code';
    }

    public function isExternalLink(): bool
    {
        return false;
    }

    public function url(): string
    {
        return str_replace(
            ['{id}', '{enum}'],
            [(string) $this->Context->activity()->id(), (string) $this->enum()],
            self::URL
        );
    }

    abstract public function enum(): int;
}
