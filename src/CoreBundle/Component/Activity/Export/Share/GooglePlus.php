<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share;

/**
 * Exporter for: Google+
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 */
class GooglePlus extends AbstractSocialSharer
{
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
