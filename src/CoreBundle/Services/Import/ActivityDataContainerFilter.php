<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Runalyze\Parser\Activity\Common\Data\ActivityDataContainer;
use Runalyze\Parser\Activity\Common\Filter\DefaultFilterCollection;
use Runalyze\Parser\Activity\Common\Filter\FilterCollection;

class ActivityDataContainerFilter
{
    protected FilterCollection $Filter;

    public function __construct(
        #[WithMonologChannel('activity_uploads')]
        private readonly LoggerInterface $logger = new NullLogger()
    ) {
        $this->initFilterCollection();
    }

    protected function initFilterCollection(): void
    {
        $this->Filter = new DefaultFilterCollection($this->logger);
    }

    public function filter(ActivityDataContainer $container): void
    {
        $this->Filter->filter($container);
    }
}
