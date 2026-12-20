<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Config;

use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\Bundle\CoreBundle\Message\BackupGenerationMessage;
use Runalyze\Bundle\CoreBundle\Message\BackupReadyMail;
use Runalyze\Bundle\CoreBundle\Message\PosterGenerationMessage;
use Runalyze\Bundle\CoreBundle\Message\PosterReadyMail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\EventListener\SendFailedMessageToFailureTransportListener;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
final class MessengerTransportsTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
    }

    private function transport(string $name): InMemoryTransport
    {
        $transport = self::getContainer()->get('messenger.transport.' . $name);
        $this->assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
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
            $this->transport($queue)->reset();
            $failed = $this->transport('failed');
            $failed->reset();
            $bus->dispatch($mail);
            $sent = $this->transport($queue)->getSent();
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
            $this->assertCount(1, $this->transport($queue)->getSent());
        }
    }

    public function testPosterMessageIsSentToThePosterTransportAndNowhereElse(): void
    {
        $poster = $this->transport('poster');
        $backup = $this->transport('backup');
        $failed = $this->transport('failed');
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
        $poster = $this->transport('poster');
        $backup = $this->transport('backup');
        $failed = $this->transport('failed');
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
