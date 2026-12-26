<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Runalyze\Bundle\CoreBundle\Component\Account\UserRole;
use Runalyze\Bundle\CoreBundle\Component\Notifications\Message\TemplateBasedMessage;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Notification;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Symfony\Component\DomCrawler\Crawler;

#[Group('requiresKernel')]
#[Group('requiresClient')]
final class AdminNotificationControllerTest extends AbstractFixturesAwareWebTestCase
{
    private const string LIST_PATH = '/admin/notifications';

    public function testNotificationIsSentToAllAccountsAndDeletedAgain(): void
    {
        $this->loginAdministrator();
        $total = $this->getEntityManager()->getRepository(Account::class)->count([]);

        $list = $this->send([
            'text' => 'Update <today>',
            'link' => 'https://example.org/news',
            'lifetime' => '7',
        ]);

        $this->assertStringContainsString('The notification has been sent. Recipients: ' . $total, $list->filter('.flash-messages .okay')->text());
        $row = $list->filter('.sent-notifications tbody tr');
        $this->assertCount(1, $row);
        $this->assertStringContainsString('Update <today>', $row->text());
        $this->assertStringContainsString('0 / ' . $total, $row->text());
        $this->assertSame('https://example.org/news', $row->filter('a')->attr('href'));

        $this->Client->request('GET', '/_internal/notifications');
        $messages = json_decode((string) $this->Client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(1, $messages);
        $this->assertSame('Update <today>', $messages[0]['text']);
        $this->assertSame('https://example.org/news', $messages[0]['link']);
        $this->assertSame('external', $messages[0]['size']);

        $this->Client->submit($row->filter('form button')->form());
        $this->assertStatusCode(303, $this->Client);
        $list = $this->Client->followRedirect();
        $this->assertStringContainsString('has been deleted for all accounts', $list->filter('.flash-messages .okay')->text());
        $this->assertCount(0, $list->filter('.sent-notifications'));
        $this->assertSame(0, $this->countNotifications());
    }

    public function testNotificationIsLimitedToTheLanguage(): void
    {
        $this->loginAdministrator();
        $this->getEmptyAccount()->setLanguage('pl');
        $this->getEntityManager()->flush();

        $list = $this->send([
            'text' => 'Cześć',
            'language' => 'pl',
        ]);
        $this->assertStringContainsString('Recipients: 1', $list->filter('.flash-messages .okay')->text());

        $list = $this->send([
            'text' => 'Hola',
            'language' => 'ca',
        ]);
        $this->assertStringContainsString('There is no account with this language.', $list->filter('.flash-messages .error')->text());
        $this->assertSame(1, $this->countNotifications());
    }

    public function testRepeatedSubmissionIsNotSentTwice(): void
    {
        $this->loginAdministrator();
        $this->send([
            'text' => 'Once',
        ]);
        $sent = $this->countNotifications();

        $list = $this->send([
            'text' => 'Once',
        ]);

        $this->assertStringContainsString('has just been sent', $list->filter('.flash-messages .error')->text());
        $this->assertSame($sent, $this->countNotifications());
    }

    /**
     * @param array<string, string> $data
     */
    #[TestWith([[
        'text' => '',
    ]])]
    #[TestWith([[
        'text' => 'text',
        'link' => 'javascript:alert(1)',
    ]])]
    #[TestWith([[
        'text' => 'text',
        'lifetime' => '0',
    ]])]
    #[TestWith([[
        'text' => 'text',
        'lifetime' => '366',
    ]])]
    #[TestWith([[
        'text' => 'ääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääääää',
    ]])]
    public function testInvalidNotificationIsRejected(array $data): void
    {
        $this->loginAdministrator();

        $this->submit($data);

        $this->assertStatusCode(422, $this->Client);
        $this->assertCount(1, $this->Client->getCrawler()->filter('.admin-area form p.error'));
        $this->assertSame(0, $this->countNotifications());
    }

    public function testNotificationsOfTheConsoleAreListedEvenIfTheTemplateIsMissing(): void
    {
        $notification = Notification::createFromMessage(
            new TemplateBasedMessage('../../../tests/CoreBundle/DataFixtures/messages/test-message.yml'),
            $this->getEmptyAccount(),
            1_700_000_000
        );
        $this->getEntityManager()->persist($notification->setData('removed-template.yml'));
        $this->loginAdministrator();

        $row = $this->Client->request('GET', self::LIST_PATH)->filter('.sent-notifications tbody tr');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('removed-template.yml', $row->text());
        $this->assertStringContainsString('0 / 1', $row->text());
    }

    public function testDeletingAMissingNotificationIsReported(): void
    {
        $this->loginAdministrator();
        $form = $this->send([
            'text' => 'Gone',
        ])->filter('.sent-notifications form button')->form();
        $this->getEntityManager()->createQuery('DELETE FROM ' . Notification::class)->execute();

        $this->Client->submit($form);

        $this->assertStringContainsString('does not exist anymore', $this->Client->followRedirect()->filter('.flash-messages .error')->text());
    }

    public function testActionsRequireCsrfToken(): void
    {
        $this->loginAdministrator();

        $this->Client->request('POST', self::LIST_PATH, [
            'announcement' => [
                'text' => 'text',
                'lifetime' => '7',
            ],
        ]);
        $this->assertStatusCode(422, $this->Client);
        $this->assertSame(0, $this->countNotifications());

        $this->Client->request('POST', self::LIST_PATH . '/1/delete');
        $this->assertStatusCode(403, $this->Client);
    }

    public function testRegularUserHasNoAccess(): void
    {
        $this->loginClient($this->Client, $this->getDefaultAccount(), 'default');

        $this->Client->request('GET', self::LIST_PATH);
        $this->assertStatusCode(403, $this->Client);

        $this->Client->request('POST', self::LIST_PATH);
        $this->assertStatusCode(403, $this->Client);
    }

    private function loginAdministrator(): void
    {
        $admin = $this->getDefaultAccount()->setRole(UserRole::Admin);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $admin, 'default');
    }

    /**
     * @param array<string, string> $data
     */
    private function submit(array $data): void
    {
        $values = [];
        foreach ($data as $field => $value) {
            $values['announcement[' . $field . ']'] = $value;
        }

        $form = $this->Client->request('GET', self::LIST_PATH)->filter('form[name="announcement"] button')->form($values);
        $this->Client->submit($form);
    }

    /**
     * @param array<string, string> $data
     */
    private function send(array $data): Crawler
    {
        $this->submit($data);
        $this->assertStatusCode(303, $this->Client);

        return $this->Client->followRedirect();
    }

    private function countNotifications(): int
    {
        return $this->getEntityManager()->getRepository(Notification::class)->count([]);
    }
}
