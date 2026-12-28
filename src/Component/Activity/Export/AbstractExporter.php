<?php

declare(strict_types=1);

namespace App\Component\Activity\Export;

use App\Component\Activity\ActivityPresentationContext;

/**
 * Create exporter for given type
 *
 * @author Hannes Christiansen
 */
abstract class AbstractExporter
{
    public function __construct(
        protected readonly ActivityPresentationContext $Context
    ) {}

    abstract public function iconClass(): string;

    abstract public function isPossible(): bool;
}
