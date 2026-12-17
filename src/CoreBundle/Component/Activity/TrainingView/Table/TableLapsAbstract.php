<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Table for laps
 *
 * @author Hannes Christiansen
 */
abstract class TableLapsAbstract
{
    public function __construct(
        protected readonly ActivityPresentationContext $Context,
        protected readonly TranslatorInterface $translator
    ) {}

    /**
     * @return array<string, mixed>
     */
    abstract public function templateData(): array;
}
