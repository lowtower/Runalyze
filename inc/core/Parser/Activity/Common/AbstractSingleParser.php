<?php

namespace Runalyze\Parser\Activity\Common;

use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Psr\Log\NullLogger;
use Runalyze\Parser\Activity\Common\Data\ActivityDataContainer;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

abstract class AbstractSingleParser implements ParserInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    protected ActivityDataContainer $Container;

    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $this->Container = new ActivityDataContainer($this->translator);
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
