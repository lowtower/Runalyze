<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\FailedJobs;

use Runalyze\Bundle\CoreBundle\Message\BackupGenerationMessage;
use Runalyze\Bundle\CoreBundle\Message\BackupReadyMail;
use Runalyze\Bundle\CoreBundle\Message\PosterGenerationMessage;
use Runalyze\Bundle\CoreBundle\Message\PosterReadyMail;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Failure\FailedMessageRepository;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;

/**
 * Lists the jobs in the failure transport, queues them again or removes them.
 */
final readonly class FailedJobManager
{
    private const int MAX_ERROR_LENGTH = 500;

    public function __construct(
        private FailedMessageRepository $failedMessages,
        private LockFactory $lockFactory,
    ) {}

    /**
     * @return list<FailedJob>
     */
    public function findAll(int $limit): array
    {
        $jobs = [];
        foreach ($this->failedMessages->all(limit: $limit) as $envelope) {
            $jobs[] = $this->describe($envelope);
        }

        return $jobs;
    }

    /**
     * Sends the job back to its queue, where a worker handles it. It stays in the list if that fails.
     *
     * @return bool false if the job does not exist (anymore)
     */
    public function retry(string $id): bool
    {
        return $this->process($id, $this->failedMessages->redispatch(...));
    }

    /**
     * @return bool false if the job does not exist (anymore)
     */
    public function remove(string $id): bool
    {
        return $this->process($id, $this->failedMessages->remove(...));
    }

    /**
     * The lock keeps two simultaneous requests from queueing the same job twice.
     *
     * @param \Closure(Envelope): void $action
     */
    private function process(string $id, \Closure $action): bool
    {
        $lock = $this->lockFactory->createLock('runalyze-failed-job-' . $id);
        $lock->acquire(true);

        try {
            $envelope = $this->failedMessages->find($id);
            if (! $envelope instanceof Envelope) {
                return false;
            }

            $action($envelope);

            return true;
        } finally {
            $lock->release();
        }
    }

    private function describe(Envelope $envelope): FailedJob
    {
        $message = $envelope->getMessage();
        $id = FailedMessageRepository::getMessageId($envelope);
        $error = $envelope->last(ErrorDetailsStamp::class)?->getExceptionMessage();

        return new FailedJob(
            is_scalar($id) ? (string) $id : '',
            $message instanceof MessageDecodingFailedException ? null : new \ReflectionClass($message)->getShortName(),
            match (true) {
                $message instanceof BackupGenerationMessage, $message instanceof PosterGenerationMessage => $message->getAccountId(),
                $message instanceof BackupReadyMail, $message instanceof PosterReadyMail => $message->accountId,
                default => null,
            },
            $envelope->last(SentToFailureTransportStamp::class)?->getOriginalReceiverName(),
            $envelope->last(RedeliveryStamp::class)?->getRedeliveredAt()->getTimestamp(),
            $error === null ? null : mb_strimwidth($error, 0, self::MAX_ERROR_LENGTH, '…'),
        );
    }
}
