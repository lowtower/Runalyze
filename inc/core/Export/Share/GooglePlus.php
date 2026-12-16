<?php

declare(strict_types=1);

/**
 * This file contains class::GooglePlus
 * @package Runalyze\Export\Share
 */

namespace Runalyze\Export\Share;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Exporter for: Google+
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 * @package Runalyze\Export\Share
 */
class GooglePlus extends AbstractSocialSharer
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

    public function iconClass(): string
    {
        return 'fab fa-google-plus color-google-plus';
    }

    public function isPossible(): bool
    {
        return $this->publicActivityUrl !== null;
    }

    public function url(): string
    {
        return 'https://plus.google.com/share?url=' . urlencode($this->publicActivityUrl . '?utm_medium=referral&utm_source=googleplus');
    }

    public function name(): string
    {
        return $this->translator->trans('Google+');
    }
}
