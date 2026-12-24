<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Config;

use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Message\BackupGenerationMessage;
use Runalyze\Bundle\CoreBundle\Message\BackupReadyMail;
use Runalyze\Bundle\CoreBundle\Message\PosterGenerationMessage;
use Runalyze\Bundle\CoreBundle\Message\PosterReadyMail;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\RecalculationManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\EventListener\ResetServicesListener;
use Symfony\Component\Messenger\EventListener\SendFailedMessageToFailureTransportListener;
use Symfony\Component\Messenger\Exception\InvalidMessageSignatureException;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Messenger\Worker;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
final class MessengerTransportsTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
    }

    private function createPosterMessage(): PosterGenerationMessage
    {
        return new PosterGenerationMessage(
            accountId: 1,
            year: 2024,
            types: ['heatmap'],
            sportId: 1,
            title: 'Title',
            size: '4000',
            backgroundColor: '#222222',
            trackColor: '#4DD2FF',
            textColor: '#FFFFFF',
            raceColor: '#FFFF00'
        );
    }

    private function createBackupMessage(): BackupGenerationMessage
    {
        return new BackupGenerationMessage(1, 'json');
    }

    #[DataProvider('transportNames')]
    public function testTransportDoesNotTouchADatabaseInTheTestEnvironment(string $name): void
    {
        $this->assertInstanceOf(InMemoryTransport::class, self::getContainer()->get('messenger.transport.' . $name));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function transportNames(): iterable
    {
        yield 'backup' => ['backup'];
        yield 'poster' => ['poster'];
        yield 'garmin' => ['garmin'];
        yield 'failed' => ['failed'];
    }

    private function backupSerializer(): SerializerInterface
    {
        $serializer = self::getContainer()->get('test.messenger_backup_serializer');
        $this->assertInstanceOf(SerializerInterface::class, $serializer);

        return $serializer;
    }

    public function testMessageSignedByTheApplicationIsRead(): void
    {
        $serializer = $this->backupSerializer();

        $envelope = $serializer->decode($serializer->encode(new Envelope($this->createBackupMessage())));

        $this->assertEquals($this->createBackupMessage(), $envelope->getMessage());
    }

    public function testUnsignedMessageIsRefused(): void
    {
        $envelope = $this->backupSerializer()
            ->decode(new PhpSerializer()->encode(new Envelope($this->createBackupMessage())));

        $failure = $envelope->getMessage();
        $this->assertInstanceOf(MessageDecodingFailedException::class, $failure);
        $this->assertInstanceOf(InvalidMessageSignatureException::class, $failure->getPrevious());
    }

    public function testMessageChangedInTheQueueIsRefused(): void
    {
        $serializer = $this->backupSerializer();
        $signed = $serializer->encode(new Envelope($this->createBackupMessage()));
        $signed['body'] = new PhpSerializer()->encode(new Envelope(new BackupGenerationMessage(2, 'json')))['body'];

        $failure = $serializer->decode($signed)->getMessage();

        $this->assertInstanceOf(MessageDecodingFailedException::class, $failure);
        $this->assertInstanceOf(InvalidMessageSignatureException::class, $failure->getPrevious());
    }

    public function testListenerThatMovesFailedMessagesToTheFailureTransportIsRegistered(): void
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        $this->assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        $listenerClasses = array_map(
            static fn (mixed $listener): string => is_array($listener) && is_object($listener[0]) ? $listener[0]::class : get_debug_type($listener),
            $dispatcher->getListeners(WorkerMessageFailedEvent::class)
        );

        $this->assertContains(SendFailedMessageToFailureTransportListener::class, $listenerClasses);
    }

    public function testWorkerResetsPendingRecalculationsAfterFailureAndSuccess(): void
    {
        $manager = self::getContainer()->get(RecalculationManager::class);
        $this->assertInstanceOf(RecalculationManager::class, $manager);
        $first = $this->createConfiguredStub(Account::class, [
            'getId' => 1,
        ]);
        $second = $this->createConfiguredStub(Account::class, [
            'getId' => 2,
        ]);
        $pending = [];
        $handler = static function (BackupReadyMail $message) use ($manager, $first, $second, &$pending): void {
            $pending[] = $manager->getNumberOfScheduledTasksFor($first);
            if ($message->accountId === 1) {
                $manager->scheduleStartTimeCalculation($first);
                throw new UnrecoverableMessageHandlingException('First delivery failed');
            }

            $manager->scheduleStartTimeCalculation($second);
        };
        $bus = new MessageBus([new HandleMessageMiddleware(new HandlersLocator([
            BackupReadyMail::class => [$handler],
        ]))]);
        $transport = new InMemoryTransport();
        $transport->send(new Envelope(new BackupReadyMail(1)));
        $transport->send(new Envelope(new BackupReadyMail(2)));
        $events = new EventDispatcher();
        $events->addSubscriber(new ResetServicesListener($manager));
        $events->addListener(WorkerRunningEvent::class, static function (WorkerRunningEvent $event): void {
            if ($event->isWorkerIdle()) {
                $event->getWorker()->stop();
            }
        });
        $worker = new Worker([
            'backup' => $transport,
        ], $bus, $events);
        $worker->run([
            'sleep' => 0,
            'time_limit' => 5,
        ]);

        $this->assertSame([0, 0], $pending);
        $this->assertCount(1, $transport->getRejected());
        $this->assertCount(1, $transport->getAcknowledged());
        $this->assertSame(0, $manager->getNumberOfScheduledTasksFor($second));
    }

    public function testDeliveryFailuresKeepOnlyTheMailOnTheFailedTransport(): void
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        $this->assertInstanceOf(MessageBusInterface::class, $bus);
        $dispatcher = self::getContainer()->get('event_dispatcher');
        $this->assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        foreach ([
            'backup' => new BackupReadyMail(1),
            'poster' => new PosterReadyMail(2, 1),
        ] as $queue => $mail) {
            $this->getMessengerTransport($queue)->reset();
            $failed = $this->getMessengerTransport('failed');
            $failed->reset();
            $bus->dispatch($mail);
            $sent = $this->getMessengerTransport($queue)->getSent();
            $this->assertCount(1, $sent);
            $this->assertEquals($mail, $sent[0]->getMessage());

            $dispatcher->dispatch(new WorkerMessageFailedEvent(
                new Envelope($mail),
                $queue,
                new UnrecoverableMessageHandlingException('Permanent failure')
            ));

            $this->assertCount(1, $failed->getSent());
            $envelope = $failed->getSent()[0];
            $this->assertEquals($mail, $envelope->getMessage());
            $this->assertSame($queue, $envelope->last(SentToFailureTransportStamp::class)?->getOriginalReceiverName());
            $this->assertCount(1, $this->getMessengerTransport($queue)->getSent());
        }
    }

    public function testPosterMessageIsSentToThePosterTransportAndNowhereElse(): void
    {
        $poster = $this->getMessengerTransport('poster');
        $backup = $this->getMessengerTransport('backup');
        $failed = $this->getMessengerTransport('failed');
        $poster->reset();
        $backup->reset();
        $failed->reset();

        $bus = self::getContainer()->get(MessageBusInterface::class);
        $this->assertInstanceOf(MessageBusInterface::class, $bus);

        $bus->dispatch($this->createPosterMessage());

        $sent = $poster->getSent();
        $this->assertCount(1, $sent);
        $this->assertInstanceOf(PosterGenerationMessage::class, $sent[0]->getMessage());
        $this->assertSame([], $backup->getSent());
        $this->assertSame([], $failed->getSent());
    }

    public function testBackupMessageIsSentToTheBackupTransportAndNowhereElse(): void
    {
        $poster = $this->getMessengerTransport('poster');
        $backup = $this->getMessengerTransport('backup');
        $failed = $this->getMessengerTransport('failed');
        $poster->reset();
        $backup->reset();
        $failed->reset();

        $bus = self::getContainer()->get(MessageBusInterface::class);
        $this->assertInstanceOf(MessageBusInterface::class, $bus);

        $bus->dispatch($this->createBackupMessage());

        $sent = $backup->getSent();
        $this->assertCount(1, $sent);
        $this->assertInstanceOf(BackupGenerationMessage::class, $sent[0]->getMessage());
        $this->assertSame([], $poster->getSent());
        $this->assertSame([], $failed->getSent());
    }
}
