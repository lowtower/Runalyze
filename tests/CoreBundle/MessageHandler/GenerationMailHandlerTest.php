<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\MessageHandler;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Message\BackupReadyMail;
use Runalyze\Bundle\CoreBundle\Message\PosterReadyMail;
use Runalyze\Bundle\CoreBundle\MessageHandler\GenerationMailHandler;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Services\AccountMailer;
use Symfony\Component\Mailer\Exception\TransportException;

#[Group('default')]
final class GenerationMailHandlerTest extends TestCase
{
    public function testRetryAndNextAccountResolveOnlyTheRequestedRecipient(): void
    {
        $first = new Account(1_700_000_000);
        $second = new Account(1_700_000_001);
        $accounts = $this->createStub(AccountRepository::class);
        $accounts->method('find')->willReturnMap([[1, $first], [2, $second]]);
        $mailer = $this->createMock(AccountMailer::class);
        $attempts = 0;
        $mailer->expects($this->exactly(2))->method('sendBackupGeneratedTo')
            ->with($first)
            ->willReturnCallback(static function () use (&$attempts): void {
                if (++$attempts === 1) {
                    throw new TransportException('Temporary failure');
                }
            });
        $mailer->expects($this->once())->method('sendPosterGeneratedTo')->with($second, 1);
        $handler = new GenerationMailHandler($accounts, $mailer);
        $message = new BackupReadyMail(1);

        try {
            $handler($message);
            $this->fail('The worker must receive the delivery failure.');
        } catch (TransportException $exception) {
            $this->assertSame('Temporary failure', $exception->getMessage());
        }

        $handler($message);
        $handler(new PosterReadyMail(2, 1));
    }

    public function testRemovedAccountReceivesNoMail(): void
    {
        $accounts = $this->createStub(AccountRepository::class);
        $accounts->method('find')->willReturn(null);
        $mailer = $this->createMock(AccountMailer::class);
        $mailer->expects($this->never())->method('sendBackupGeneratedTo');
        $mailer->expects($this->never())->method('sendPosterGeneratedTo');
        $handler = new GenerationMailHandler($accounts, $mailer);

        $handler(new BackupReadyMail(1));
        $handler(new PosterReadyMail(2, 1));
    }
}
