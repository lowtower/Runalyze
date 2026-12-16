<?php

declare(strict_types=1);

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;

/**
 * This file contains class::TableLapsAbstract
 * @package Runalyze\DataObjects\Training\View\Section
 */

/**
 * Table for laps
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
abstract class TableLapsAbstract
{
    protected \Runalyze\Data\Laps\Laps $Laps;

    /**
     * Code
     */
    protected string $Code = '';

    public function __construct(
        protected ActivityPresentationContext $Context
    ) {
        $this->setCode();
    }

    abstract protected function setCode();

    final public function getCode(): string
    {
        return $this->Code;
    }
}
