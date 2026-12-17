<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share;

/**
 * Exporter for: social sharing
 *
 * @author Hannes Christiansen
 */
abstract class AbstractSocialSharer extends AbstractSharer
{
    public function isExternalLink(): bool
    {
        return true;
    }
}
