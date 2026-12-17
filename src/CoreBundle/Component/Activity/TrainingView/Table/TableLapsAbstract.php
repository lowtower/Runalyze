<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Data\Laps\Laps;

/**
 * Table for laps
 *
 * @author Hannes Christiansen
 */
abstract class TableLapsAbstract
{
    protected Laps $Laps;

    /**
     * Code
     */
    protected string $Code = '';

    public function __construct(
        protected ActivityPresentationContext $Context
    ) {
        $this->setCode();
    }

    abstract protected function setCode(): void;

    final public function getCode(): string
    {
        return $this->Code;
    }
}
