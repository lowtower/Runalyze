<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller\ExternalRestApi;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\AccountApiTokenRepository;
use Runalyze\Bundle\CoreBundle\Security\Api\ApiTokenManager;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Runalyze\Bundle\CoreBundle\Tests\Security\TwoFactor\EnablesTwoFactorTrait;

#[Group('requiresKernel')]
#[Group('requiresClient')]
#[Group('requiresDoctrine')]
final class ApiAuthenticationTest extends AbstractFixturesAwareWebTestCase
{
    use EnablesTwoFactorTrait;

    private const string PASSWORD = 'api-authentication-test-password';

    private const string UNKNOWN_TOKEN = 'runalyze_0123456789012345678901234567890123456789';

    private const int MAX_ATTEMPTS = 5;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = $this->registerUniqueAccount(self::PASSWORD);
        $this->Client->setServerParameter('REMOTE_ADDR', '10.' . implode('.', [random_int(0, 255), random_int(0, 255), random_int(1, 254)]));
    }

    public function testMissingCredentialsAreRequested(): void
    {
        $this->Client->request('POST', '/api/import/activity');

        $this->assertStatusCode(401, $this->Client);
        $this->assertSame('Basic realm="Runalyze API"', $this->Client->getResponse()->headers->get('WWW-Authenticate'));
    }

    #[TestWith([false, 200])]
    #[TestWith([true, 401])]
    public function testPasswordIsOnlySufficientWithoutTwoFactorAuthentication(bool $twoFactorEnabled, int $expectedStatusCode): void
    {
        if ($twoFactorEnabled) {
            $this->enableTwoFactor($this->account);
        }

        $this->requestApi(self::PASSWORD);

        $this->assertStatusCode($expectedStatusCode, $this->Client);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testTokenGivesAccessWithAndWithoutTwoFactorAuthentication(bool $twoFactorEnabled): void
    {
        if ($twoFactorEnabled) {
            $this->enableTwoFactor($this->account);
        }

        $token = $this->tokenManager()
            ->create($this->account, 'Upload script');

        $this->requestApi($token);
        $this->assertStatusCode(200, $this->Client);
        $this->requestApi($token);
        $this->assertStatusCode(200, $this->Client);
        $this->assertNotNull(self::getContainer()->get(AccountApiTokenRepository::class)->findAllForAccount($this->account)[0]->getLastUsedAt());
    }

    public function testUsingATokenKeepsThePassword(): void
    {
        $passwordHash = $this->account->getPassword();

        $this->requestApi($this->tokenManager()->create($this->account, 'Upload script'));

        $this->getEntityManager()->refresh($this->account);
        $this->assertSame($passwordHash, $this->account->getPassword());
    }

    public function testTokenOfAnotherAccountIsRejected(): void
    {
        $this->requestApi($this->tokenManager()->create($this->getDefaultAccount(), 'Other account'));

        $this->assertStatusCode(401, $this->Client);
    }

    public function testRevokedTokenIsRejected(): void
    {
        $token = $this->tokenManager()
            ->create($this->account, 'Upload script');
        $id = self::getContainer()->get(AccountApiTokenRepository::class)->findAllForAccount($this->account)[0]->getId();
        $this->assertNotNull($id);
        $this->assertTrue($this->tokenManager()->revoke($this->account, $id));

        $this->requestApi($token);

        $this->assertStatusCode(401, $this->Client);
    }

    public function testTokenOfASuspendedAccountIsRejected(): void
    {
        $token = $this->tokenManager()
            ->create($this->account, 'Upload script');
        $this->account->setSuspended(true);
        $this->getEntityManager()->flush();

        $this->requestApi($token);

        $this->assertStatusCode(401, $this->Client);
    }

    public function testWrongTokensAreThrottled(): void
    {
        $token = $this->tokenManager()
            ->create($this->account, 'Upload script');

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; ++$attempt) {
            $this->requestApi(self::UNKNOWN_TOKEN);
            $this->assertStatusCode(401, $this->Client);
        }

        $this->requestApi($token);

        $this->assertStatusCode(401, $this->Client);
    }

    public function testTokenDoesNotGiveAccessToTheWebInterface(): void
    {
        $this->Client->request('GET', '/dashboard', server: $this->credentials($this->tokenManager()->create($this->account, 'Upload script')));

        $this->assertStatusCode(401, $this->Client);
    }

    private function requestApi(string $password): void
    {
        $this->Client->request('POST', '/api/import/activity', server: $this->credentials($password));
    }

    /**
     * @return array<string, string>
     */
    private function credentials(string $password): array
    {
        return [
            'PHP_AUTH_USER' => $this->account->getUsername(),
            'PHP_AUTH_PW' => $password,
        ];
    }

    private function tokenManager(): ApiTokenManager
    {
        return self::getContainer()->get(ApiTokenManager::class);
    }
}
