<?php

declare(strict_types=1);

/**
 * This file contains class::AbstractExporter
 * @package Runalyze\Export
 */

namespace Runalyze\Export;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;


/**
 * Create exporter for given type
 *
 * @author Hannes Christiansen
 * @package Runalyze\Export
 */
abstract class AbstractExporter
{
    public function __construct(
        protected ?ActivityPresentationContext $Context
    ) {}

    abstract public function iconClass(): string;

    abstract public function isPossible(): bool;
}
