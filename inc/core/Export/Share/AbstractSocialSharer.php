<?php

declare(strict_types=1);

/**
 * This file contains class::AbstractSocialSharer
 * @package Runalyze\Export\Share
 */

namespace Runalyze\Export\Share;

use Runalyze\View\Activity\Context;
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
        ?Context $context,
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
