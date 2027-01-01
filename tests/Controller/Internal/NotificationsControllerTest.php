<?php

declare(strict_types=1);

namespace App\Tests\Controller\Internal;

use App\Component\Account\UserRole;
use App\Component\Notifications\Message\BackupReadyMessage;
use App\Component\Notifications\Message\TemplateBasedMessage;
use App\Entity\Account;
use App\Entity\Notification;
use App\Repository\NotificationRepository;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class NotificationsControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected NotificationRepository $NotificationRepository;

    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->NotificationRepository = $this->getEntityManager()->getRepository(Notification::class);
        $this->Account = $this->getDefaultAccount();
    }

    protected function insertMessageFor(Account $account): int
    {
        $notification = Notification::createFromMessage(
            new TemplateBasedMessage('../../../tests/DataFixtures/messages/test-message.yml'),
            $account,
            10
        );

        $this->NotificationRepository->save($notification);

        return $this->idOf($notification);
    }

    private function readToken(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/settings/account');
        $this->assertStatusCode(200, $client);
        $token = $crawler->filter('meta[name="runalyze-notifications-read-token"]')->attr('content');
        $this->assertNotNull($token);
        $this->assertNotSame('', $token);

        return $token;
    }

    public function testThatReadAllNotificationsActionMarksNotificationAsReadForCurrentAccount(): void
    {
        $id = $this->insertMessageFor($this->Account);

        $client = $this->makeClient();
        $this->loginClient($client, $this->getDefaultAccount(), 'default');
        $token = $this->readToken($client);
        $client->request('POST', '/_internal/notifications/read/all', [
            '_token' => $token,
        ]);

        $this->isSuccessful($client->getResponse());
        $this->assertTrue($this->findFresh(Notification::class, $id)?->wasRead());
    }

    public function testThatReadAllNotificationsActionDoesNotAffectNotificationsOfOtherAccounts(): void
    {
        $ownNotificationId = $this->insertMessageFor($this->Account);
        $otherAccountNotificationId = $this->insertMessageFor($this->getEmptyAccount());

        $client = $this->makeClient();
        $this->loginClient($client, $this->getDefaultAccount(), 'default');
        $token = $this->readToken($client);
        $client->request('POST', '/_internal/notifications/read/all', [
            '_token' => $token,
        ]);

        $this->isSuccessful($client->getResponse());
        $this->assertTrue($this->findFresh(Notification::class, $ownNotificationId)?->wasRead());
        $this->assertFalse($this->findFresh(Notification::class, $otherAccountNotificationId)?->wasRead());
    }

    public function testThatReadNotificationThrowsAccessDeniedForUnknownId(): void
    {
        $client = $this->makeAuthenticatedClient();
        $token = $this->readToken($client);
        $client->request('POST', '/_internal/notifications/read/314159', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(404, $client);
    }

    public function testThatReadNotificationThrowsAccessDeniedForWrongUser(): void
    {
        $id = $this->insertMessageFor($this->Account);

        $client = $this->makeClient();
        $this->loginClient($client, $this->getEmptyAccount(), 'default');
        $token = $this->readToken($client);
        $client->request('POST', '/_internal/notifications/read/' . $id, [
            '_token' => $token,
        ]);

        $this->assertStatusCode(404, $client);
        $this->assertFalse($this->findFresh(Notification::class, $id)?->wasRead());
    }

    public function testThatReadNotificationWorksForCorrectUser(): void
    {
        $id = $this->insertMessageFor($this->Account);

        $client = $this->makeClient();
        $this->loginClient($client, $this->getDefaultAccount(), 'default');
        $token = $this->readToken($client);
        $client->request('POST', '/_internal/notifications/read/' . $id, [
            '_token' => $token,
        ]);

        $this->isSuccessful($client->getResponse());
        $this->assertTrue($this->findFresh(Notification::class, $id)?->wasRead());
    }

    public function testReadAllUsesTheImpersonatedAccountUntilTheAdminExits(): void
    {
        $admin = $this->getEmptyAccount()->setRole(UserRole::Admin);
        $this->Account->setAllowSupport(true);
        $this->getEntityManager()->flush();
        $adminId = $this->insertMessageFor($admin);
        $userId = $this->insertMessageFor($this->Account);
        $this->loginClient($this->Client, $admin, 'default');

        $this->switchUser($this->Client, $this->Account->getUsername());
        $this->assertStatusCode(302, $this->Client);
        $this->Client->request('POST', '/_internal/notifications/read/all', [
            '_token' => $this->readToken($this->Client),
            'account' => $admin->getId(),
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertTrue($this->findFresh(Notification::class, $userId)?->wasRead());
        $this->assertFalse($this->findFresh(Notification::class, $adminId)?->wasRead());

        $this->exitImpersonation($this->Client);
        $this->assertStatusCode(302, $this->Client);
        $this->Client->request('POST', '/_internal/notifications/read/all', [
            '_token' => $this->readToken($this->Client),
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertTrue($this->findFresh(Notification::class, $adminId)?->wasRead());
    }

    public function testReadActionsRejectGetAndInvalidCsrfTokensWithoutChangingNotifications(): void
    {
        $id = $this->insertMessageFor($this->Account);
        $client = $this->makeAuthenticatedClient();

        foreach (['/_internal/notifications/read/all', '/_internal/notifications/read/' . $id] as $url) {
            $client->request('GET', $url);
            $this->assertStatusCode(405, $client);
            $this->assertFalse($this->findFresh(Notification::class, $id)?->wasRead());

            $token = $this->readToken($client);
            $client->request('POST', $url . '?_token=' . rawurlencode($token));
            $this->assertStatusCode(403, $client);
            $client->jsonRequest('POST', $url, [
                '_token' => $token,
            ]);
            $this->assertStatusCode(403, $client);
            $this->assertFalse($this->findFresh(Notification::class, $id)?->wasRead());

            foreach ([[], [
                '_token' => 'invalid',
            ]] as $parameters) {
                $client->request('POST', $url, $parameters);
                $this->assertStatusCode(403, $client);
                $this->assertFalse($this->findFresh(Notification::class, $id)?->wasRead());
            }
        }
    }

    public function testReadActionsRequireAuthentication(): void
    {
        $client = $this->makeClient();

        foreach (['/_internal/notifications/read/all', '/_internal/notifications/read/314159'] as $url) {
            $client->request('POST', $url);
            $this->isSuccessful($client->getResponse(), false);
        }
    }

    public function testThatNewNotificationActionIsEmptyForEmptyAccount(): void
    {
        $this->insertMessageFor($this->Account);

        $client = $this->makeClient();
        $this->loginClient($client, $this->getEmptyAccount(), 'default');
        $client->request('GET', '/_internal/notifications');

        $this->assertEquals(
            json_encode([]),
            $client->getResponse()
                ->getContent()
        );
    }

    public function testThatNewNotificationActionUsesLastRequestTimestamp(): void
    {
        $this->insertMessageFor($this->Account);

        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/_internal/notifications?last_request=10');

        $this->assertSame('[]', $client->getResponse()->getContent());
    }

    public function testThatNewNotificationActionRejectsInvalidLastRequestValues(): void
    {
        $client = $this->makeAuthenticatedClient();

        foreach ([
            '/_internal/notifications?last_request=invalid',
            '/_internal/notifications?last_request[]=10',
        ] as $url) {
            $client->request('GET', $url);

            $this->assertStatusCode(400, $client);
        }
    }

    public function testThatNewNotificationActionReturnsCorrectTextAndLink(): void
    {
        $id = $this->insertMessageFor($this->Account);

        $client = $this->makeClient();
        $this->loginClient($client, $this->getDefaultAccount(), 'default');
        $client->request('GET', '/_internal/notifications');

        $this->assertEquals(
            json_encode([[
                'id' => $id,
                'link' => 'https://github.com/lowtower/Runalyze',
                'text' => 'foobar',
                'internal' => false,
                'createdAt' => 10,
            ]]),
            $client->getResponse()
                ->getContent()
        );
    }

    public function testInternalNotificationLinksAreMarkedAsInternal(): void
    {
        $notification = Notification::createFromMessage(new BackupReadyMessage(), $this->Account, 10);
        $this->NotificationRepository->save($notification);
        $client = $this->makeClient();
        $this->loginClient($client, $this->getDefaultAccount(), 'default');
        $client->request('GET', '/_internal/notifications');

        $this->assertStatusCode(200, $client);
        $messages = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(1, $messages);
        $this->assertSame('/tools/backup', $messages[0]['link']);
        $this->assertTrue($messages[0]['internal']);
        $this->assertArrayNotHasKey('size', $messages[0]);
    }
}
