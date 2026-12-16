<?php

declare(strict_types=1);

/**
 * This file contains class::AbstractSocialSharer
 * @package Runalyze\Export\Share
 */

namespace Runalyze\Export\Share;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Exporter for: social sharing
 *
 * @author Hannes Christiansen
 * @package Runalyze\Export\Share
 */
abstract class AbstractSocialSharer extends AbstractSharer
{
    public function __construct(
        ?ActivityPresentationContext $context,
        ?string $publicActivityUrl = null,
        ?string $shareImageUrl = null,
        ?TranslatorInterface $translator = null
    ) {
        parent::__construct($context, $publicActivityUrl, $shareImageUrl, $translator);
    }

    public function isExternalLink(): bool
    {
        return true;
    }
}
