<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Psr\Log\LoggerInterface;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\AccountFiles;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class AccountControllerTest extends AbstractFixturesAwareWebTestCase
{
    private const string RECOVERY_MESSAGE = 'If the account exists and a new link can be issued, a password recovery email will be sent. The link is valid for 24 hours.';

    protected Account $Account;

    private MockClock $clock;

    private string $dataDirectory;

    private ?IOException $removalFailure = null;

    protected function setUp(): void
    {
        parent::setUp();

        self::getContainer()->get('app.cache.password_recovery')->clear();
        $this->Account = $this->getDefaultAccount();
        $clock = self::getContainer()->get(MockClock::class);
        $this->assertInstanceOf(MockClock::class, $clock);
        $this->clock = $clock;

        // Deletions must not touch the files of the installation the tests run in.
        $this->dataDirectory = sys_get_temp_dir() . '/account-self-deletion-' . bin2hex(random_bytes(8));
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('remove')
            ->willReturnCallback(function (string|iterable $files): void {
                if ($this->removalFailure instanceof IOException) {
                    throw $this->removalFailure;
                }

                new Filesystem()->remove($files);
            });
        self::getContainer()->set(AccountFiles::class, new AccountFiles($this->dataDirectory, $filesystem));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->dataDirectory);
        parent::tearDown();
    }

    /**
     * @throws RuntimeException if no form's name attribute contains $partialFormName
     */
    private function getFormByName(Crawler $crawler, string $partialFormName): Form
    {
        $forms = $crawler->filter('form');

        for ($i = 0; $i < $forms->count(); $i++) {
            $formNode = $forms->eq($i);
            $name = $formNode->attr('name') ?? '';

            if (str_contains($name, $partialFormName)) {
                return $formNode->form();
            }
        }

        if ($forms->count() === 1) {
            return $forms->eq(0)->form();
        }

        $availableNames = $forms->each(fn ($node) => $node->attr('name') ?? '(no name)');
        throw new RuntimeException(sprintf(
            'No form with name attribute containing "%s" found. Available forms: %s',
            $partialFormName,
            implode(', ', $availableNames)
        ));
    }

    /**
     * @throws RuntimeException if no field name contains $partialName
     */
    private function findFieldName(Form $form, string $partialName): string
    {
        foreach (array_keys($form->all()) as $name) {
            if (str_contains($name, $partialName)) {
                return $name;
            }
        }

        throw new RuntimeException(sprintf(
            'No field containing "%s" found. Available fields: %s',
            $partialName,
            implode(', ', array_keys($form->all()))
        ));
    }

    private function submitRecoveryRequest(string $identifier, string $locale = 'en'): Crawler
    {
        $crawler = $this->Client->request('GET', '/' . $locale . '/account/recover');
        $form = $this->getFormByName($crawler, 'form');
        $form[$this->findFieldName($form, 'username')] = $identifier;

        return $this->Client->submit($form);
    }

    public function testDeleteAccountActionShowsProblemPageForUnknownHash(): void
    {
        $this->Client->request('GET', '/en/account/delete/00000000000000000000000000000000');

        $this->assertStatusCode(200, $this->Client);
    }

    public function testDeleteAccountActionShowsConfirmationPageForKnownHash(): void
    {
        $this->Account->setNewDeletionHash($this->clock->now()->getTimestamp());
        $this->getEntityManager()
            ->flush();
        $hash = $this->Account->getDeletionHash();

        $crawler = $this->Client->request('GET', '/en/account/delete/' . $hash);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString($this->Account->getUsername(), $crawler->filter('body')->text());
    }

    private function confirmDeletion(?string $hash): void
    {
        $this->assertNotNull($hash);
        $this->Client->request('GET', '/en/account/delete/' . $hash);
        $this->Client->submitForm('Delete account');
    }

    public function testDeletionLinkExpiresAfterOneDay(): void
    {
        $this->Account->setNewDeletionHash($this->clock->now()->getTimestamp());
        $this->getEntityManager()
            ->flush();
        $hash = $this->Account->getDeletionHash();
        $accountId = $this->idOf($this->Account);

        $this->clock->sleep(86399);
        $this->Client->request('GET', '/en/account/delete/' . $hash);
        $form = $this->Client->getCrawler()->selectButton('Delete account')->form();

        $this->clock->sleep(1);
        $page = $this->Client->request('GET', '/en/account/delete/' . $hash);
        $this->assertStringContainsString('The link is wrong or has expired.', $page->filter('p.error')->text());

        $page = $this->Client->submit($form);
        $this->assertStringContainsString('The link is wrong or has expired.', $page->filter('p.error')->text());
        $this->assertInstanceOf(Account::class, $this->findFresh(Account::class, $accountId));
    }

    public function testAccountIsNotDeletedByLinkOrWithoutCsrfToken(): void
    {
        $this->Account->setNewDeletionHash($this->clock->now()->getTimestamp());
        $this->getEntityManager()
            ->flush();
        $url = '/en/account/delete/' . $this->Account->getDeletionHash() . '/confirmed';
        $accountId = $this->idOf($this->Account);

        $this->Client->request('GET', $url);
        $this->assertStatusCode(405, $this->Client);

        $this->Client->request('POST', $url);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $this->Client->getCrawler()->filter('form button[type="submit"]'));

        $this->assertInstanceOf(Account::class, $this->findFresh(Account::class, $accountId));
    }

    public function testDeleteAccountConfirmedActionShowsProblemPageForUnknownHash(): void
    {
        $this->Client->request('POST', '/en/account/delete/00000000000000000000000000000000/confirmed');

        $this->assertStatusCode(200, $this->Client);
    }

    public function testDeleteAccountConfirmedActionDeletesTheAccount(): void
    {
        $this->Account->setNewDeletionHash($this->clock->now()->getTimestamp());
        $this->getEntityManager()
            ->flush();
        $hash = $this->Account->getDeletionHash();
        $accountId = $this->idOf($this->Account);

        $this->confirmDeletion($hash);

        $this->assertStatusCode(200, $this->Client);
        $this->assertNull($this->findFresh(Account::class, $accountId));
    }

    public function testDeletionRemovesTheFilesOfTheAccountOnly(): void
    {
        $this->Account->setNewDeletionHash($this->clock->now()->getTimestamp());
        $this->getEntityManager()
            ->flush();
        $id = $this->idOf($this->Account);
        $own = [
            'backup-tool/backup/' . $id . '-runalyze-backup.json.gz',
            'poster/' . $id . '-poster.png',
            'import/accounts/' . $id . '/activity.fit',
        ];
        $foreign = 'poster/' . $this->idOf($this->getEmptyAccount()) . '-poster.png';
        foreach ([...$own, $foreign] as $file) {
            new Filesystem()->dumpFile($this->dataDirectory . '/' . $file, '');
        }

        $this->Client->request('GET', '/en/account/delete/' . $this->Account->getDeletionHash());
        $this->assertFileExists($this->dataDirectory . '/' . $own[0]);
        $this->Client->submitForm('Delete account');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $this->Client->getCrawler()->filter('p.warning'));
        foreach ($own as $file) {
            $this->assertFileDoesNotExist($this->dataDirectory . '/' . $file);
        }

        $this->assertFileExists($this->dataDirectory . '/' . $foreign);
    }

    public function testFilesThatCannotBeRemovedAreReportedAndLogged(): void
    {
        $this->Account->setNewDeletionHash($this->clock->now()->getTimestamp());
        $this->getEntityManager()
            ->flush();
        $hash = $this->Account->getDeletionHash();
        $id = $this->idOf($this->Account);
        $this->removalFailure = new IOException('/secret/path');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('error')
            ->with($this->stringContains('files of the deleted account'), [
                'account' => $id,
                'exception' => $this->removalFailure,
            ]);
        self::getContainer()->set(LoggerInterface::class, $logger);
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->confirmDeletion($hash);

        $this->assertStatusCode(200, $this->Client);
        $page = $this->Client->getCrawler();
        $this->assertStringContainsString('Your account has been deleted.', $page->filter('p.info')->text());
        $this->assertStringContainsString('Some of your files could not be removed.', $page->filter('p.warning')->text());
        $this->assertStringNotContainsString('/secret/path', $page->html());
        $this->assertNull($this->findFresh(Account::class, $id));
        $this->assertNull(self::getContainer()->get('security.token_storage')->getToken());
    }

    public function testDeleteAccountConfirmedActionInvalidatesSessionOfLoggedInAccountBeingDeleted(): void
    {
        $this->Account->setNewDeletionHash($this->clock->now()->getTimestamp());
        $this->getEntityManager()
            ->flush();
        $hash = $this->Account->getDeletionHash();

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/settings/account');
        $this->assertStatusCode(200, $this->Client);

        $this->confirmDeletion($hash);
        $this->assertStatusCode(200, $this->Client);

        $this->Client->request('GET', '/settings/account');
        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testDeleteAccountConfirmedActionDoesNotInvalidateSessionOfADifferentLoggedInAccount(): void
    {
        $otherAccount = $this->getEmptyAccount();
        $otherAccount->setNewDeletionHash($this->clock->now()->getTimestamp());
        $this->getEntityManager()
            ->flush();
        $hash = $otherAccount->getDeletionHash();

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/settings/account');
        $this->assertStatusCode(200, $this->Client);

        $this->confirmDeletion($hash);
        $this->assertStatusCode(200, $this->Client);

        $this->Client->request('GET', '/settings/account');
        $this->assertStatusCode(200, $this->Client);
    }

    public function testActivateAccountActionActivatesAccountWithValidHash(): void
    {
        $this->Account->setNewActivationHash();
        $this->getEntityManager()
            ->flush();
        $hash = $this->Account->getActivationHash();
        $accountId = $this->idOf($this->Account);

        $this->Client->request('GET', '/en/account/activate/' . $hash);

        $this->assertStatusCode(200, $this->Client);
        $reloaded = $this->findFresh(Account::class, $accountId);
        $this->assertInstanceOf(Account::class, $reloaded);
        $this->assertNull($reloaded->getActivationHash());
    }

    public function testActivateAccountActionShowsAlreadyActivatedForKnownUsernameAndInvalidHash(): void
    {
        $crawler = $this->Client->request(
            'GET',
            '/en/account/activate/00000000000000000000000000000000/' . $this->Account->getUsername()
        );

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Your account has already been activated.', $crawler->filter('body')->text());
    }

    public function testInvalidActivationLinkRevealsNeitherPendingAccountsNorMailAddresses(): void
    {
        $link = '/en/account/activate/00000000000000000000000000000000/';
        $crawler = $this->Client->request('GET', $link . rawurlencode($this->Account->getMail()));

        $this->assertStringContainsString('The activation did not work.', $crawler->filter('body')->text());

        $this->Account->setNewActivationHash();
        $this->getEntityManager()->flush();
        $crawler = $this->Client->request('GET', $link . $this->Account->getUsername());

        $this->assertStringContainsString('The activation did not work.', $crawler->filter('body')->text());
    }

    public function testActivateAccountActionShowsProblemForUnknownUsernameAndInvalidHash(): void
    {
        $crawler = $this->Client->request('GET', '/en/account/activate/00000000000000000000000000000000/unknown-user');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('The activation did not work.', $crawler->filter('body')->text());
    }

    public function testActivateAccountActionShowsProblemForUnknownHashAndNoUsername(): void
    {
        $this->Client->request('GET', '/en/account/activate/00000000000000000000000000000000');

        $this->assertStatusCode(200, $this->Client);
    }

    public function testRecoverActionRendersFormOnGet(): void
    {
        $this->Client->request('GET', '/en/account/recover');

        $this->assertStatusCode(200, $this->Client);
    }

    public function testSubmittingRecoverActionWithUnknownUsernameShowsGenericResponse(): void
    {
        $crawler = $this->submitRecoveryRequest('this-user-does-not-exist');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(self::RECOVERY_MESSAGE, $crawler->filter('body')->text());
        $this->assertEmailCount(0);
    }

    #[DataProvider('invalidRecoveryTokens')]
    public function testRecoveryRejectsInvalidOrMissingCsrfToken(?string $token): void
    {
        $crawler = $this->Client->request('GET', '/en/account/recover');
        $form = $this->getFormByName($crawler, 'form');
        $values = $form->getPhpValues();
        $values['form']['username'] = $this->Account->getUsername();

        if ($token === null) {
            unset($values['form']['_token']);
        } else {
            $values['form']['_token'] = $token;
        }

        $crawler = $this->Client->request('POST', '/en/account/recover', $values);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString(self::RECOVERY_MESSAGE, $crawler->filter('body')->text());
        $this->assertEmailCount(0);
        $reloaded = $this->findFresh(Account::class, $this->idOf($this->Account));
        $this->assertInstanceOf(Account::class, $reloaded);
        $this->assertNull($reloaded->getChangepwHash());
        $this->assertNull($reloaded->getChangepwTimelimit());
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function invalidRecoveryTokens(): iterable
    {
        yield 'missing' => [null];
        yield 'invalid' => ['invalid-token'];
    }

    /**
     * @param string|list<string>|null $identifier
     */
    #[DataProvider('invalidRecoveryIdentifiers')]
    public function testRecoveryRejectsMissingEmptyAndMalformedIdentifier(string|array|null $identifier): void
    {
        $crawler = $this->Client->request('GET', '/en/account/recover');
        $values = $this->getFormByName($crawler, 'form')->getPhpValues();

        if ($identifier === null) {
            unset($values['form']['username']);
        } else {
            $values['form']['username'] = $identifier;
        }

        $crawler = $this->Client->request('POST', '/en/account/recover', $values);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString(self::RECOVERY_MESSAGE, $crawler->filter('body')->text());
        $this->assertEmailCount(0);
        $reloaded = $this->findFresh(Account::class, $this->idOf($this->Account));
        $this->assertInstanceOf(Account::class, $reloaded);
        $this->assertNull($reloaded->getChangepwHash());
    }

    /**
     * @return iterable<string, array{string|list<string>|null}>
     */
    public static function invalidRecoveryIdentifiers(): iterable
    {
        yield 'missing' => [null];
        yield 'empty' => [''];
        yield 'array' => [
            ['unexpected'],
        ];
    }

    public function testRecoveryIpLimitAppliesToPostsAcrossLocalesAndDoesNotTrustForwardedHeaders(): void
    {
        $this->Client->setServerParameter('REMOTE_ADDR', '198.51.100.10');
        $this->Client->request('GET', '/en/account/recover');
        $this->assertStatusCode(200, $this->Client);

        for ($attempt = 0; $attempt < 10; ++$attempt) {
            $locale = $attempt % 2 === 0 ? 'en' : 'de';
            $this->Client->request(
                'POST',
                '/' . $locale . '/account/recover',
                [
                    'form' => [
                        'username' => 'unknown-user',
                    ],
                ],
                [],
                [
                    'HTTP_X_FORWARDED_FOR' => '203.0.113.' . ($attempt + 1),
                ]
            );
            $this->assertStatusCode(200, $this->Client);
        }

        $this->Client->request('GET', '/en/account/recover');
        $this->assertStatusCode(200, $this->Client);
        $username = $this->Account->getUsername();
        $this->submitRecoveryRequest($username);
        $this->assertStatusCode(429, $this->Client);
        $retryAfter = $this->Client->getResponse()->headers->get('Retry-After');
        $this->assertNotNull($retryAfter);
        $this->assertGreaterThan(0, (int) $retryAfter);
        $this->assertEmailCount(0);

        $reloaded = $this->findFresh(Account::class, $this->idOf($this->Account));
        $this->assertInstanceOf(Account::class, $reloaded);
        $this->assertNull($reloaded->getChangepwHash());
        $this->assertNull($reloaded->getChangepwTimelimit());

        $this->Client->setServerParameter('REMOTE_ADDR', '198.51.100.11');
        $crawler = $this->submitRecoveryRequest($username);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(self::RECOVERY_MESSAGE, $crawler->filter('body')->text());
        $this->assertEmailCount(1);
    }

    #[WithEnvironmentVariable('PASSWORD_RECOVERY_IP_LIMIT', '1')]
    #[WithEnvironmentVariable('REGISTRATION_IP_LIMIT', '1')]
    public function testTrustedProxySharesEachLimitAcrossLocalesAndIpv6AddressesWithinOneNetwork(): void
    {
        $trustedProxies = Request::getTrustedProxies();
        $trustedHeaders = Request::getTrustedHeaderSet() & 0b111111;
        self::getContainer()->get('app.cache.registration')->clear();
        $this->Client->setServerParameter('REMOTE_ADDR', '192.0.2.1');
        Request::setTrustedProxies(['192.0.2.1'], Request::HEADER_X_FORWARDED_FOR);

        try {
            foreach (['/account/recover', '/register'] as $path) {
                $this->Client->setServerParameter('HTTP_X_FORWARDED_FOR', '2001:db8:1:2::1');
                $this->Client->request('POST', '/en' . $path);
                $this->assertStatusCode(200, $this->Client);

                $this->Client->setServerParameter('HTTP_X_FORWARDED_FOR', '2001:db8:1:2::2');
                $this->Client->request('POST', '/de' . $path);
                $this->assertStatusCode(429, $this->Client);

                $this->Client->setServerParameter('HTTP_X_FORWARDED_FOR', '2001:db8:1:3::1');
                $this->Client->request('POST', '/en' . $path);
                $this->assertStatusCode(200, $this->Client);
            }
        } finally {
            Request::setTrustedProxies($trustedProxies, $trustedHeaders);
        }
    }

    public function testRecoveryAccountLimitIsSharedByUsernameAndEmailAcrossClientIps(): void
    {
        $accountId = $this->idOf($this->Account);
        $username = $this->Account->getUsername();
        $mail = $this->Account->getMail();

        foreach ([$username, $mail, $username] as $index => $identifier) {
            $this->Client->setServerParameter('REMOTE_ADDR', '198.51.100.' . ($index + 20));
            $crawler = $this->submitRecoveryRequest($identifier);
            $this->assertStatusCode(200, $this->Client);
            $this->assertStringContainsString(self::RECOVERY_MESSAGE, $crawler->filter('body')->text());
            $this->assertEmailCount($index + 1);
        }

        $reloaded = $this->findFresh(Account::class, $accountId);
        $this->assertInstanceOf(Account::class, $reloaded);
        $hash = $reloaded->getChangepwHash();
        $deadline = $reloaded->getChangepwTimelimit();
        $this->assertNotNull($hash);

        $this->clock->sleep(1);
        $this->Client->setServerParameter('REMOTE_ADDR', '198.51.100.30');
        $crawler = $this->submitRecoveryRequest($mail);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(self::RECOVERY_MESSAGE, $crawler->filter('body')->text());
        $this->assertEmailCount(3);

        $reloaded = $this->findFresh(Account::class, $accountId);
        $this->assertInstanceOf(Account::class, $reloaded);
        $this->assertSame($hash, $reloaded->getChangepwHash());
        $this->assertSame($deadline, $reloaded->getChangepwTimelimit());

        $otherAccount = $this->getEmptyAccount();
        $crawler = $this->submitRecoveryRequest($otherAccount->getUsername());
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(self::RECOVERY_MESSAGE, $crawler->filter('body')->text());
        $this->assertEmailCount(4);
        $other = $this->findFresh(Account::class, $this->idOf($otherAccount));
        $this->assertInstanceOf(Account::class, $other);
        $this->assertNotNull($other->getChangepwHash());
    }

    public function testRecoveryByEmailOnlyTargetsTheMatchingAccount(): void
    {
        $otherAccount = $this->getEmptyAccount();
        $crawler = $this->Client->request('GET', '/en/account/recover');
        $form = $this->getFormByName($crawler, 'form');
        $form[$this->findFieldName($form, 'username')] = $otherAccount->getMail();

        $this->Client->submit($form);

        $this->assertStatusCode(200, $this->Client);
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(\Symfony\Component\Mime\RawMessage::class, $email);
        $this->assertEmailAddressContains($email, 'To', $otherAccount->getMail());

        $target = $this->findFresh(Account::class, $this->idOf($otherAccount));
        $this->assertInstanceOf(Account::class, $target);
        $this->assertNotNull($target->getChangepwHash());
        $this->assertSame($this->clock->now()->getTimestamp() + 86400, $target->getChangepwTimelimit());
        $untouched = $this->findFresh(Account::class, $this->idOf($this->Account));
        $this->assertInstanceOf(Account::class, $untouched);
        $this->assertNull($untouched->getChangepwHash());
        $this->assertNull($untouched->getChangepwTimelimit());
    }

    public function testSubmittingRecoverActionWithKnownUsernameSetsChangePasswordHash(): void
    {
        $this->assertNull($this->Account->getChangepwHash());

        $crawler = $this->Client->request('GET', '/en/account/recover');
        $form = $this->getFormByName($crawler, 'form');

        $form[$this->findFieldName($form, 'username')] = $this->Account->getUsername();

        $crawler = $this->Client->submit($form);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(self::RECOVERY_MESSAGE, $crawler->filter('body')->text());
        $this->assertEmailCount(1);

        $reloaded = $this->findFresh(Account::class, $this->idOf($this->Account));
        $this->assertInstanceOf(Account::class, $reloaded);
        $this->assertNotNull($reloaded->getChangepwHash());
        $this->assertSame($this->clock->now()->getTimestamp() + 86400, $reloaded->getChangepwTimelimit());
    }

    public function testRecoverForHashActionShowsInvalidHashPageForUnknownHash(): void
    {
        $this->Client->request('GET', '/en/account/recover/00000000000000000000000000000000');

        $this->assertStatusCode(200, $this->Client);
    }

    public function testRecoverForHashActionRendersFormForValidHash(): void
    {
        $this->Account->setNewChangePasswordHash($this->clock->now()->getTimestamp());
        $this->getEntityManager()
            ->flush();
        $hash = $this->Account->getChangepwHash();

        $crawler = $this->Client->request('GET', '/en/account/recover/' . $hash);

        $this->assertStatusCode(200, $this->Client);
        $form = $this->getFormByName($crawler, 'recover_password');
        $this->assertCount(1, $crawler->filter('form'));
        $this->assertSame('/en/account/recover/' . $hash, $crawler->filter('form[name="recover_password"]')->attr('action'));
        $this->assertTrue($form->has('recover_password[plainPassword][first]'));
        $this->assertTrue($form->has('recover_password[_token]'));
        $this->assertFalse($form->has('recover_password[changepw_hash]'));
    }

    #[TestWith(['missing'])]
    #[TestWith(['invalid'])]
    #[TestWith(['request'])]
    #[TestWith(['previous link'])]
    public function testPasswordChangeRequiresACsrfTokenForTheCurrentLink(string $source): void
    {
        $now = $this->clock->now()->getTimestamp();
        $originalPassword = $this->Account->getPassword();
        $token = 'invalid-token';
        if ($source === 'previous link') {
            $this->Account->setNewChangePasswordHash($now);
            $this->getEntityManager()->flush();
            $crawler = $this->Client->request('GET', '/en/account/recover/' . $this->Account->getChangepwHash());
            $token = $crawler->filter('input[name="recover_password[_token]"]')->attr('value');
        } elseif ($source === 'request') {
            $crawler = $this->Client->request('GET', '/en/account/recover');
            $token = $crawler->filter('input[name="form[_token]"]')->attr('value');
        }

        $this->assertNotEmpty($token);
        $this->Account->setNewChangePasswordHash($now);
        $this->getEntityManager()->flush();
        $hash = $this->Account->getChangepwHash();
        $path = '/en/account/recover/' . $hash;
        $crawler = $this->Client->request('GET', $path);
        $values = $crawler->filter('form')->form()->getPhpValues();
        $values['recover_password']['plainPassword'] = [
            'first' => 'brand-new-password-123',
            'second' => 'brand-new-password-123',
        ];
        if ($source === 'missing') {
            unset($values['recover_password']['_token']);
        } else {
            $values['recover_password']['_token'] = $token;
        }

        $crawler = $this->Client->request('POST', $path, $values);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('The CSRF token is invalid', $crawler->filter('body')->text());
        $reloaded = $this->findFresh(Account::class, $this->idOf($this->Account));
        $this->assertInstanceOf(Account::class, $reloaded);
        $this->assertSame($originalPassword, $reloaded->getPassword());
        $this->assertSame($hash, $reloaded->getChangepwHash());
        $this->assertSame($now + 86400, $reloaded->getChangepwTimelimit());
    }

    #[DataProvider('provideInvalidRecoveryDeadlines')]
    public function testRecoverForHashActionRejectsMissingOrExpiredDeadline(?int $secondsUntilExpiry): void
    {
        $now = $this->clock->now()->getTimestamp();
        $this->Account->setNewChangePasswordHash($now);
        $this->Account->setChangepwTimelimit($secondsUntilExpiry === null ? null : $now + $secondsUntilExpiry);
        $this->getEntityManager()->flush();

        $crawler = $this->Client->request('GET', '/en/account/recover/' . $this->Account->getChangepwHash());

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Your password recovery link is not valid.', $crawler->filter('body')->text());
        $this->assertCount(0, $crawler->filter('form[name="recover_password"]'));
    }

    /**
     * @return iterable<string, array{?int}>
     */
    public static function provideInvalidRecoveryDeadlines(): iterable
    {
        yield 'missing deadline' => [null];
        yield 'exact expiry' => [0];
        yield 'expired' => [-1];
    }

    public function testRecoveryExpiresBetweenRenderingAndSubmittingThePasswordForm(): void
    {
        $now = $this->clock->now()->getTimestamp();
        $this->Account->setNewChangePasswordHash($now - 86399);
        $this->getEntityManager()->flush();
        $hash = $this->Account->getChangepwHash();
        $originalPassword = $this->Account->getPassword();
        $accountId = $this->idOf($this->Account);

        $crawler = $this->Client->request('GET', '/en/account/recover/' . $hash);
        $form = $this->getFormByName($crawler, 'recover_password');
        $form[$this->findFieldName($form, 'plainPassword][first]')] = 'brand-new-password-123';
        $form[$this->findFieldName($form, 'plainPassword][second]')] = 'brand-new-password-123';

        $this->clock->sleep(1);
        $crawler = $this->Client->submit($form);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Your password recovery link is not valid.', $crawler->filter('body')->text());

        $reloaded = $this->findFresh(Account::class, $accountId);
        $this->assertInstanceOf(Account::class, $reloaded);
        $this->assertSame($originalPassword, $reloaded->getPassword());
        $this->assertSame($hash, $reloaded->getChangepwHash());
        $this->assertSame($now + 1, $reloaded->getChangepwTimelimit());
    }

    public function testSubmittingValidRecoverForHashFormChangesPasswordAndRemovesHash(): void
    {
        $this->Account->setNewChangePasswordHash($this->clock->now()->getTimestamp());
        $this->getEntityManager()
            ->flush();
        $hash = $this->Account->getChangepwHash();
        $originalPasswordHash = $this->Account->getPassword();

        $crawler = $this->Client->request('GET', '/en/account/recover/' . $hash);
        $form = $this->getFormByName($crawler, 'recover_password');

        $newPasswordFirstField = $this->findFieldName($form, 'plainPassword][first]');
        $newPasswordSecondField = $this->findFieldName($form, 'plainPassword][second]');

        $form[$newPasswordFirstField] = 'brand-new-password-123';
        $form[$newPasswordSecondField] = 'brand-new-password-123';

        $this->Client->submit($form);

        $this->assertStatusCode(200, $this->Client);

        $reloaded = $this->findFresh(Account::class, $this->idOf($this->Account));
        $this->assertInstanceOf(Account::class, $reloaded);
        $this->assertNotSame($originalPasswordHash, $reloaded->getPassword());
        $this->assertNull($reloaded->getChangepwHash());
        $this->assertNull($reloaded->getChangepwTimelimit());

        $this->assertTrue(password_verify('brand-new-password-123', $reloaded->getPassword()));
    }

    public function testSubmittingRecoverForHashFormWithMismatchedPasswordsDoesNotChangePassword(): void
    {
        $this->Account->setNewChangePasswordHash($this->clock->now()->getTimestamp());
        $this->getEntityManager()
            ->flush();
        $hash = $this->Account->getChangepwHash();
        $originalPasswordHash = $this->Account->getPassword();

        $crawler = $this->Client->request('GET', '/en/account/recover/' . $hash);
        $form = $this->getFormByName($crawler, 'recover_password');

        $newPasswordFirstField = $this->findFieldName($form, 'plainPassword][first]');
        $newPasswordSecondField = $this->findFieldName($form, 'plainPassword][second]');

        $form[$newPasswordFirstField] = 'brand-new-password-123';
        $form[$newPasswordSecondField] = 'does-not-match';

        $this->Client->submit($form);

        $this->assertStatusCode(200, $this->Client);

        $reloaded = $this->findFresh(Account::class, $this->idOf($this->Account));
        $this->assertInstanceOf(Account::class, $reloaded);
        $this->assertSame($originalPasswordHash, $reloaded->getPassword());
        $this->assertNotNull($reloaded->getChangepwHash());
    }
}
