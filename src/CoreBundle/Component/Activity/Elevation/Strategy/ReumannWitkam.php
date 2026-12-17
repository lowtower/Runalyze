<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Elevation\Strategy;

use RuntimeException;

/**
 * Smoothing strategy: Reumann-Witkamm
 *
 * @author Hannes Christiansen
 * @see http://psimpl.sourceforge.net/reumann-witkam.html
 */
final class ReumannWitkam extends AbstractStrategy
{
    /**
     * @throws RuntimeException always, because this strategy is not implemented
     */
    public function runSmoothing(): never
    {
        throw new RuntimeException('Not implemented.');
    }
}
