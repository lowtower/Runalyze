<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Component\Account\TimezoneIds;
use App\Component\Notifications\Message\TemplateBasedMessage;
use App\Entity\Account;
use App\Entity\Notification;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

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
            new TemplateBasedMessage('../../../tests/DataFixtures/messages/test-message.yml'),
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
        $this->assertSame('/_internal/notifications', $crawler->filter('meta[name="runalyze-notifications-list-url"]')->attr('content'));
        $this->assertSame('1', $crawler->filter('#new-notifications-menu')->attr('data-notifications-since'));
        $this->assertCount(1, $crawler->filter('#new-notifications-menu summary .new-notifications-indicator[hidden]'));
        $this->assertCount(1, $crawler->filter('#new-notifications-menu button[type="button"][data-notifications-permission]'));
        $this->assertCount(1, $crawler->filter('#main #full-notifications-list[data-notifications-list]'));
        $this->assertCount(1, $crawler->filter('#panels'));
        $this->assertCount(2, $crawler->filter('#full-notifications-list li[data-id]'));
        $this->assertStringNotContainsString('Runalyze.Notifications.setLastRequestTime(', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('Runalyze.Notifications.bindToList(', (string) $this->Client->getResponse()->getContent());

        $notifications = $this->getEntityManager()
            ->getRepository(Notification::class)
            ->findAllFor($this->Account);
        $this->assertCount(2, $notifications);
    }

    #[TestWith(['en', 'America/New_York', '2023-11-14T17:13:20-05:00', "Nov 14, 2023, 5:13\u{202F}PM"])]
    #[TestWith(['de', 'Europe/Berlin', '2023-11-14T23:13:20+01:00', '14. Nov. 2023, 23:13'])]
    public function testNotificationTimeUsesTheAccountLanguageAndTimezone(string $language, string $timezone, string $datetime, string $label): void
    {
        $this->Account->setLanguage($language)->setTimezone(TimezoneIds::idOf($timezone));
        $this->persistNotificationFor($this->Account);

        $this->loginClient($this->Client, $this->Account, 'default');
        $session = $this->Client->getSession();
        $this->assertInstanceOf(SessionInterface::class, $session);
        $session->set('_locale', $language);
        $session->save();
        $crawler = $this->Client->request('GET', '/notifications');

        $this->assertStatusCode(200, $this->Client);
        $time = $crawler->filter('#full-notifications-list time');
        $this->assertCount(1, $time);
        $this->assertSame($datetime, $time->attr('datetime'));
        $this->assertSame($label, $time->text(null, false));
        $this->assertCount(0, $crawler->filter('relative-time'));
    }
}
