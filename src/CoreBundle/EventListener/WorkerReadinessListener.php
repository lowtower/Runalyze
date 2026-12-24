<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\EventListener;

use RuntimeException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;

final class WorkerReadinessListener
{
    private bool $ready = false;

    /**
     * @param string $markerPath empty to disable the marker
     */
    public function __construct(
        private readonly string $markerPath
    ) {}

    /**
     * @throws RuntimeException
     */
    #[AsEventListener(event: WorkerRunningEvent::class)]
    #[AsEventListener(event: WorkerMessageReceivedEvent::class)]
    public function markReady(): void
    {
        if ($this->ready || $this->markerPath === '') {
            return;
        }

        if (file_put_contents($this->markerPath, (string) getmypid()) === false) {
            throw new RuntimeException('Cannot write Messenger worker readiness marker.');
        }

        $this->ready = true;
    }
}
