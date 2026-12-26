<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller;

use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Runalyze\Bundle\CoreBundle\Component\Account\UserRole;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Message\BackupGenerationMessage;
use Runalyze\Bundle\CoreBundle\Message\BackupReadyMail;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\Connection;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransport;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;

#[Group('requiresKernel')]
#[Group('requiresClient')]
final class AdminFailedJobControllerTest extends AbstractFixturesAwareWebTestCase
{
    private const string LIST_PATH = '/admin/system/failed-jobs';

    private \Doctrine\DBAL\Connection $connection;

    private DoctrineTransport $failedTransport;

    protected function setUp(): void
    {
        parent::setUp();

        // The in-memory transport of the test environment forgets its messages between two requests.
        $serializer = self::getContainer()->get('test.messenger_backup_serializer');
        $this->assertInstanceOf(SerializerInterface::class, $serializer);
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $this->failedTransport = new DoctrineTransport(new Connection([
            'queue_name' => 'failed',
        ], $this->connection), $serializer);
        self::getContainer()->set('messenger.transport.failed', $this->failedTransport);
    }

    public function testListShowsTheFailedJobs(): void
    {
        $target = $this->getEmptyAccount();
        $this->addFailedJob(new BackupGenerationMessage((int) $target->getId(), 'json'), new \RuntimeException('Disk is <full>'));
        $this->loginAdministrator();

        $system = $this->Client->request('GET', '/admin/system');
        $list = $this->Client->click($system->filter('.system-health a')->link());

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('no-store', (string) $this->Client->getResponse()->headers->get('Cache-Control'));
        $this->assertCount(1, $list->filter('nav li.active a[href="/admin/system"]'));
        $cells = $list->filter('.failed-jobs tbody tr td');
        $this->assertSame('#1 BackupGenerationMessage', trim($cells->eq(0)->text()));
        $this->assertSame('backup', trim($cells->eq(1)->text()));
        $this->assertSame('/admin/accounts/' . $target->getId(), $cells->eq(2)->filter('a')->attr('href'));
        $this->assertStringContainsString('2026-01-02', $cells->eq(3)->text());
        $this->assertSame('Disk is <full>', trim($cells->eq(4)->text()));
    }

    public function testListWithoutFailedJobs(): void
    {
        $this->loginAdministrator();

        $this->assertCount(0, $this->Client->request('GET', '/admin/system')->filter('.system-health a'));
        $list = $this->Client->request('GET', self::LIST_PATH);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('There are no failed jobs.', $list->filter('.panel-content')->text());
    }

    public function testUnreadableTransportIsReported(): void
    {
        $this->connection->executeStatement('CREATE TABLE messenger_messages (id INTEGER)');
        $this->loginAdministrator();

        $list = $this->Client->request('GET', self::LIST_PATH);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('The failed jobs cannot be read.', $list->filter('.panel-content')->text());
        $this->assertStringNotContainsString('queue_name', $list->text());
    }

    public function testListIsLimited(): void
    {
        for ($i = 0; $i < 51; ++$i) {
            $this->addFailedJob(new BackupReadyMail(1));
        }

        $this->loginAdministrator();

        $list = $this->Client->request('GET', self::LIST_PATH);

        $this->assertCount(50, $list->filter('.failed-jobs tbody tr'));
        $this->assertStringContainsString('Only 50 jobs are shown.', $list->filter('.panel-content')->text());
    }

    public function testRetriedJobReturnsToItsQueueWithAValidSignature(): void
    {
        $message = new BackupGenerationMessage((int) $this->getEmptyAccount()->getId(), 'json');
        $this->addFailedJob($message);
        $this->addFailedJob(new BackupReadyMail(1));
        $this->loginAdministrator();

        $list = $this->Client->request('GET', self::LIST_PATH);
        $this->submitJobForm($list, 1, 'retry');

        $this->assertStatusCode(303, $this->Client);
        $queue = self::getContainer()->get('messenger.transport.backup');
        $this->assertInstanceOf(InMemoryTransport::class, $queue);
        $this->assertCount(1, $queue->getSent());
        $this->assertEquals($message, $queue->getSent()[0]->getMessage());
        $this->assertNull($queue->getSent()[0]->last(SentToFailureTransportStamp::class));
        $this->assertSame(1, $this->failedTransport->getMessageCount());
        $list = $this->Client->followRedirect();
        $this->assertStringContainsString('The job has been queued again.', $list->text());
        $this->assertCount(1, $list->filter('.failed-jobs tbody tr'));
    }

    public function testUnreadableJobIsKeptWhenTheRetryFails(): void
    {
        $unsigned = new PhpSerializer()->encode(new Envelope(new BackupGenerationMessage(1, 'json')));
        $this->addFailedJob(new MessageDecodingFailedException('No signature', encodedEnvelope: $unsigned));
        $this->loginAdministrator();

        $list = $this->Client->request('GET', self::LIST_PATH);
        $this->assertStringContainsString('Unreadable message', $list->filter('.failed-jobs tbody')->text());
        $this->submitJobForm($list, 1, 'retry');

        $this->assertStatusCode(303, $this->Client);
        $queue = self::getContainer()->get('messenger.transport.backup');
        $this->assertInstanceOf(InMemoryTransport::class, $queue);
        $this->assertCount(0, $queue->getSent());
        $this->assertSame(1, $this->failedTransport->getMessageCount());
        $this->assertStringContainsString('The job could not be queued again.', $this->Client->followRedirect()->text());
    }

    public function testJobCanBeRemovedOnce(): void
    {
        $this->addFailedJob(new BackupReadyMail(1));
        $this->loginAdministrator();

        $list = $this->Client->request('GET', self::LIST_PATH);
        $this->submitJobForm($list, 1, 'remove');

        $this->assertStatusCode(303, $this->Client);
        $this->assertSame(0, $this->failedTransport->getMessageCount());
        $this->assertStringContainsString('The job has been removed.', $this->Client->followRedirect()->text());

        $this->submitJobForm($list, 1, 'remove');
        $this->assertStringContainsString('The job is no longer in the list.', $this->Client->followRedirect()->text());
    }

    #[TestWith(['retry'])]
    #[TestWith(['remove'])]
    public function testActionsRequireACsrfToken(string $action): void
    {
        $this->addFailedJob(new BackupReadyMail(1));
        $this->loginAdministrator();

        $this->Client->request('POST', self::LIST_PATH . '/1/' . $action);

        $this->assertStatusCode(403, $this->Client);
        $this->assertSame(1, $this->failedTransport->getMessageCount());
    }

    public function testRegularUserHasNoAccess(): void
    {
        $this->loginClient($this->Client, $this->getDefaultAccount(), 'default');

        $this->Client->request('GET', self::LIST_PATH);

        $this->assertStatusCode(403, $this->Client);
    }

    private function loginAdministrator(): Account
    {
        $administrator = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $administrator, 'default');

        return $administrator;
    }

    private function submitJobForm(Crawler $list, int $id, string $action): void
    {
        $this->Client->submit($list->filter(sprintf('form[action$="/%d/%s"] button', $id, $action))->form());
    }

    private function addFailedJob(object $message, \Throwable $error = new \RuntimeException('Failed')): void
    {
        $this->failedTransport->send(new Envelope($message, [
            new SentToFailureTransportStamp('backup'),
            new RedeliveryStamp(0, new \DateTimeImmutable('2026-01-02 12:00:00')),
            ErrorDetailsStamp::create($error),
        ]));
    }
}
