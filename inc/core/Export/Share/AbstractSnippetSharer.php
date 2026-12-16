<?php

declare(strict_types=1);

/**
 * This file contains class::AbstractSnippetSharer
 * @package Runalyze\Export\Share
 */

namespace Runalyze\Export\Share;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Exporter for: code snippets
 *
 * @author Hannes Christiansen
 * @package Runalyze\Export\Share
 */
abstract class AbstractSnippetSharer extends AbstractSharer
{
    public function __construct(
        ?ActivityPresentationContext $context,
        ?string $publicActivityUrl = null,
        ?string $shareImageUrl = null,
        ?TranslatorInterface $translator = null
    ) {
        parent::__construct($context, $publicActivityUrl, $shareImageUrl, $translator);
    }

    /**
     * @var string
     */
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

    abstract public function display(string $activityUrl, bool $isLocalhost): void;
}
