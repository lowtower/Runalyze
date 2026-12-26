<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller\Settings;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Runalyze\Bundle\CoreBundle\Component\Account\UserRole;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\AccountApiToken;
use Runalyze\Bundle\CoreBundle\Repository\AccountApiTokenRepository;
use Runalyze\Bundle\CoreBundle\Security\Api\ApiTokenManager;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Symfony\Component\DomCrawler\Crawler;

#[Group('requiresKernel')]
#[Group('requiresClient')]
#[Group('requiresDoctrine')]
final class ApiTokenControllerTest extends AbstractFixturesAwareWebTestCase
{
    private const string PATH = '/settings/api-tokens';

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = $this->getDefaultAccount();
    }

    public function testAccountSettingsLinkToTheApiTokens(): void
    {
        $this->loginClient($this->Client, $this->account, 'default');

        $page = $this->Client->request('GET', '/settings/account');

        $this->assertCount(1, $page->filter('a[href="' . self::PATH . '"]'));
    }

    public function testCreatedTokenIsShownOnceAndStoredAsHash(): void
    {
        $this->loginClient($this->Client, $this->account, 'default');
        $this->Client->request('GET', self::PATH);

        $page = $this->createToken('My <script>');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('no-store', (string) $this->Client->getResponse()->headers->get('Cache-Control'));
        $token = $page->filter('#new-api-token')
            ->text();
        $this->assertMatchesRegularExpression('/\Arunalyze_[A-Za-z0-9]{40}\z/', $token);
        $this->assertSame(hash('sha256', $token), $this->tokens()[0]->getHash());

        $page = $this->Client->request('GET', self::PATH);
        $this->assertStringNotContainsString($token, $page->html());
        $this->assertSame('My <script>', $page->filter('#api-tokens tbody td')->first()->text());
    }

    #[TestWith([''])]
    #[TestWith([101])]
    public function testTokenNeedsAValidName(string|int $name): void
    {
        $this->loginClient($this->Client, $this->account, 'default');
        $this->Client->request('GET', self::PATH);

        $this->createToken(is_int($name) ? str_repeat('x', $name) : $name);

        $this->assertStatusCode(422, $this->Client);
        $this->assertSame([], $this->tokens());
    }

    public function testUserCanRevokeAToken(): void
    {
        $this->tokenManager()
            ->create($this->account, 'First');
        $this->tokenManager()
            ->create($this->account, 'Second');
        $this->loginClient($this->Client, $this->account, 'default');
        $page = $this->Client->request('GET', self::PATH);

        $this->Client->submit($page->filter('#api-tokens form')->first()->form());
        $this->assertStatusCode(302, $this->Client);

        $this->assertSame(['Second'], array_map(static fn (AccountApiToken $token): string => $token->getName(), $this->tokens()));
    }

    public function testTokenOfAnotherAccountCannotBeRevoked(): void
    {
        $this->tokenManager()
            ->create($this->account, 'Own');
        $this->tokenManager()
            ->create($this->getEmptyAccount(), 'Other');
        $otherToken = self::getContainer()->get(AccountApiTokenRepository::class)->findAllForAccount($this->getEmptyAccount())[0];
        $this->loginClient($this->Client, $this->account, 'default');
        $csrfToken = $this->Client->request('GET', self::PATH)
            ->filter('#api-tokens input[name="_token"]')
            ->attr('value');

        $this->Client->request('POST', self::PATH . '/' . $otherToken->getId() . '/revoke', [
            '_token' => $csrfToken,
        ]);

        $this->assertStatusCode(404, $this->Client);
        $this->assertCount(1, self::getContainer()->get(AccountApiTokenRepository::class)->findAllForAccount($this->getEmptyAccount()));
    }

    public function testRevokingRequiresACsrfToken(): void
    {
        $this->tokenManager()
            ->create($this->account, 'Own');
        $this->loginClient($this->Client, $this->account, 'default');

        $this->Client->request('POST', self::PATH . '/' . $this->tokens()[0]->getId() . '/revoke');

        $this->assertStatusCode(403, $this->Client);
        $this->assertCount(1, $this->tokens());
    }

    public function testOlderLoginMustBeConfirmed(): void
    {
        $this->loginClient($this->Client, $this->account, 'default', time() - 31 * 60);

        $this->Client->request('GET', self::PATH);
        $this->assertStatusCode(302, $this->Client);

        $this->assertCount(1, $this->Client->followRedirect()->filter('input[name="_username"][readonly]'));
    }

    public function testAdministratorCannotManageTokensOfAnotherAccount(): void
    {
        $administrator = $this->getEmptyAccount()
            ->setRole(UserRole::Admin);
        $this->account->setAllowSupport(true);
        $this->getEntityManager()->flush();
        $this->loginClient($this->Client, $administrator, 'default');
        $this->switchUser($this->Client, $this->account->getUsername());

        $this->Client->request('GET', self::PATH);

        $this->assertStatusCode(403, $this->Client);
    }

    private function createToken(string $name): Crawler
    {
        return $this->Client->submitForm('Create API token', [
            'create_api_token[name]' => $name,
        ]);
    }

    /**
     * @return list<AccountApiToken>
     */
    private function tokens(): array
    {
        $this->getEntityManager()->clear();

        return self::getContainer()->get(AccountApiTokenRepository::class)->findAllForAccount($this->getDefaultAccount());
    }

    private function tokenManager(): ApiTokenManager
    {
        return self::getContainer()->get(ApiTokenManager::class);
    }
}
