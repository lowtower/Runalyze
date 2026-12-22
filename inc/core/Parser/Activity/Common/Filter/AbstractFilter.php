<?php

namespace Runalyze\Parser\Activity\Common\Filter;

use Psr\Log\LoggerAwareInterface;
use Psr\Log\NullLogger;
use Runalyze\Parser\Common\LoggerTrait;

abstract class AbstractFilter implements FilterInterface, LoggerAwareInterface
{
    use LoggerTrait;

    public function __construct()
    {
        $this->setLogger(new NullLogger());
    }
}
