<?php

namespace Runalyze\Parser\Activity\Common;

use Psr\Log\LoggerAwareInterface;
use Psr\Log\NullLogger;
use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityDataContainer;
use Runalyze\Parser\Common\LoggerTrait;

abstract class AbstractSingleParser implements ParserInterface, LoggerAwareInterface
{
    use LoggerTrait;

    protected ActivityDataContainer $Container;

    public function __construct()
    {
        $this->Container = new ActivityDataContainer();
        $this->setLogger(new NullLogger());
    }

    public function getNumberOfActivities(): int
    {
        return 1;
    }

    public function getActivityDataContainer(int $index = 0): ActivityDataContainer
    {
        return $this->Container;
    }
}
