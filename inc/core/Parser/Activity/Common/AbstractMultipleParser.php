<?php

namespace Runalyze\Parser\Activity\Common;

use Psr\Log\LoggerAwareInterface;
use Psr\Log\NullLogger;
use Runalyze\Parser\Activity\Common\Data\ActivityDataContainer;
use Runalyze\Parser\Common\LoggerTrait;

abstract class AbstractMultipleParser implements ParserInterface, LoggerAwareInterface
{
    use LoggerTrait;

    /**
     * @var ActivityDataContainer[]
     */
    protected array $Container = [];

    public function __construct()
    {
        $this->setLogger(new NullLogger());
    }

    public function getNumberOfActivities(): int
    {
        return count($this->Container);
    }

    public function getActivityDataContainer(int $index = 0): ActivityDataContainer
    {
        return $this->Container[$index];
    }
}
