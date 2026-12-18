<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller;

use Runalyze\Bundle\CoreBundle\Component\Notifications\Message\TemplateBasedMessage;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Notification;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class NotificationsControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->getDefaultAccount();
    }

    private function persistNotificationFor(Account $account): void
    {
        $notification = Notification::createFromMessage(
            new TemplateBasedMessage('../../../tests/CoreBundle/DataFixtures/messages/test-message.yml'),
            $account,
            1_700_000_000
        );

        $this->getEntityManager()
            ->persist($notification);
        $this->getEntityManager()
            ->flush();
    }

    public function testNewNotificationsActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/notifications');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testNewNotificationsActionIsAccessibleForLoggedInUser(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/notifications');

        $this->assertStatusCode(200, $this->Client);
    }

    public function testNewNotificationsActionPassesOnlyTheCurrentAccountsNotificationsToTheTemplate(): void
    {
        $this->persistNotificationFor($this->Account);
        $this->persistNotificationFor($this->Account);
        $this->persistNotificationFor($this->getEmptyAccount());

        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/notifications');

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('1', $crawler->filter('#new-notifications-menu')->attr('data-notifications-since'));
        $this->assertCount(1, $crawler->filter('#new-notifications-menu button[type="button"][data-notifications-permission]'));
        $this->assertCount(1, $crawler->filter('#full-notifications-list[data-notifications-list]'));
        $this->assertCount(2, $crawler->filter('#full-notifications-list li[data-id]'));
        $this->assertStringNotContainsString('Runalyze.Notifications.setLastRequestTime(', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('Runalyze.Notifications.bindToList(', (string) $this->Client->getResponse()->getContent());

        $notifications = $this->getEntityManager()
            ->getRepository(Notification::class)
            ->findAllFor($this->Account);
        $this->assertCount(2, $notifications);
    }
}
