<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\DataFixtures;

use Doctrine\Common\DataFixtures\ReferenceRepository;
use Doctrine\ORM\EntityManager;
use Doctrine\Persistence\ObjectManager;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;
use LogicException;
use Runalyze\Bundle\CoreBundle\Component\Account\Registration;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Common\IdentifiableEntityInterface;
use Runalyze\Bundle\CoreBundle\Entity\EquipmentType;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\ORM\LoadAccountData;
use Runalyze\Model\Account\UserRole;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionFactoryInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Authentication\AuthenticationMethod;
use Symfony\Component\Security\Core\Authentication\Token\AbstractToken;
use Symfony\Component\Security\Core\User\UserInterface;
use Throwable;

abstract class AbstractFixturesAwareWebTestCase extends WebTestCase
{
    protected const AUTHENTICATED_USERNAME = 'default';

    protected const AUTHENTICATED_PASSWORD = 'defaultPassword';

    private const int RESPONSE_EXCERPT_LENGTH = 2000;

    protected KernelBrowser $Client;

    protected ReferenceRepository $Fixtures;

    /**
     * @var list<class-string>|null
     */
    protected ?array $FixtureClasses = null;

    private ?ObjectManager $EntityManager = null;

    private string $PreviousPhpTimezone;

    private ?string $PreviousEnvironmentTimezone = null;

    private function rememberTimezone(): void
    {
        $this->PreviousPhpTimezone = date_default_timezone_get();
        $this->PreviousEnvironmentTimezone = getenv('TZ') ?: null;
    }

    private function restoreTimezone(): void
    {
        if ($this->PreviousEnvironmentTimezone === null) {
            putenv('TZ');
        } else {
            putenv('TZ=' . $this->PreviousEnvironmentTimezone);
        }

        date_default_timezone_set($this->PreviousPhpTimezone);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberTimezone();

        $this->FixtureClasses ??= [
            LoadAccountData::class,
        ];

        $databaseTool = static::getContainer()->get(DatabaseToolCollection::class);
        $this->Fixtures = $databaseTool->get()
            ->withDatabaseCacheEnabled(false)
            ->loadFixtures($this->FixtureClasses)
            ->getReferenceRepository();

        $this->Client = $this->getContainer()
            ->get('test.client');
        $this->Client->disableReboot();

        $this->EntityManager = $this->getContainer()
            ->get('doctrine')
            ->getManager();
        $this->EntityManager->clear();
    }

    /**
     * Logs in through KernelBrowser::loginUser() and passes $firewallName explicitly. Without it,
     * loginUser()'s $firewallContext parameter defaults to "main", so the token ends up stored in
     * the session under "_security_main" instead of "_security_{$firewallName}" - Symfony's
     * ContextListener then never finds it again on the next request for firewalls not named "main"
     * (e.g. this project's "default" firewall), leaving every subsequent request unauthenticated.
     */
    public function loginClient(KernelBrowser $client, UserInterface $user, string $firewallName, ?int $passwordEnteredAt = null): void
    {
        $client->loginUser($user, $firewallName);

        $token = $client->getContainer()
            ->get('security.untracked_token_storage')
            ->getToken();
        $this->assertInstanceOf(AbstractToken::class, $token);
        $token->setAuthenticationProofs([
            AuthenticationMethod::PASSWORD => $passwordEnteredAt ?? time(),
        ]);

        $session = $client->getSession();
        $this->assertInstanceOf(SessionInterface::class, $session);
        $session->set('_security_' . $firewallName, serialize($token));
        $session->save();
    }

    protected function switchUser(KernelBrowser $client, string $username): void
    {
        $client->request('GET', '/dashboard');
        $request = $client->getRequest();
        $container = $client->getContainer()
            ->get('test.service_container');
        $requestStack = $container->get('request_stack');
        $requestStack->push($request);
        $token = $container->get('security.csrf.token_manager')
            ->getToken('switch_user')
            ->getValue();
        $request->getSession()
            ->save();
        $requestStack->pop();

        $client->request('POST', '/switch-user', [
            '_switch_user' => $username,
            '_csrf_token' => $token,
            '_target_path' => '/dashboard',
        ]);
    }

    protected function exitImpersonation(KernelBrowser $client): void
    {
        $client->request('GET', '/dashboard');
        $client->submitForm('Exit impersonation');
    }

    protected function switchUser(KernelBrowser $client, string $username): void
    {
        $client->request('GET', '/dashboard');
        $request = $client->getRequest();
        $container = $client->getContainer()
            ->get('test.service_container');
        $requestStack = $container->get('request_stack');
        $requestStack->push($request);
        $token = $container->get('security.csrf.token_manager')
            ->getToken('switch_user')
            ->getValue();
        $request->getSession()
            ->save();
        $requestStack->pop();

        $client->request('POST', '/switch-user', [
            '_switch_user' => $username,
            '_csrf_token' => $token,
            '_target_path' => '/dashboard',
        ]);
    }

    protected function exitImpersonation(KernelBrowser $client): void
    {
        $client->request('GET', '/dashboard');
        $client->submitForm('Exit impersonation');
    }

    /**
     * Boots a fresh kernel and returns a new client for it.
     *
     * @param array<string, mixed> $server
     */
    protected function makeClient(array $server = []): KernelBrowser
    {
        static::ensureKernelShutdown();

        return static::createClient([], $server);
    }

    /**
     * Same as makeClient(), but authenticates via HTTP basic auth as the default fixture account.
     *
     * @param array<string, mixed> $server
     */
    protected function makeAuthenticatedClient(array $server = []): KernelBrowser
    {
        return $this->makeClient(array_merge($server, [
            'PHP_AUTH_USER' => self::AUTHENTICATED_USERNAME,
            'PHP_AUTH_PW' => self::AUTHENTICATED_PASSWORD,
        ]));
    }

    public static function assertStatusCode(int $expectedStatusCode, KernelBrowser $client): void
    {
        $response = $client->getResponse();

        self::assertSame(
            $expectedStatusCode,
            $response->getStatusCode(),
            self::describeResponse($response)
        );
    }

    public static function isSuccessful(Response $response, bool $success = true): void
    {
        $description = self::describeResponse($response);

        if ($success) {
            self::assertTrue($response->isSuccessful(), 'The response was not successful: ' . $description);
        } else {
            self::assertFalse($response->isSuccessful(), 'The response was successful: ' . $description);
        }
    }

    private static function describeResponse(Response $response): string
    {
        $content = (string) preg_replace('/\x1b\[[0-9;]*m/', '', (string) $response->getContent());

        try {
            $title = new Crawler($content)->filter('title');

            if (\count($title) > 0) {
                return sprintf('[%d] %s', $response->getStatusCode(), trim($title->text()));
            }
        } catch (Throwable) {
        }

        return sprintf('[%d] %s', $response->getStatusCode(), substr($content, 0, self::RESPONSE_EXCERPT_LENGTH));
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            $this->restoreTimezone();
        }

        if ($this->EntityManager instanceof EntityManager) {
            $this->EntityManager->close();
            $this->EntityManager = null;
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    protected function createSessionWithAttributes(array $attributes): void
    {
        $sessionFactory = static::getContainer()->get('session.factory');
        $this->assertInstanceOf(SessionFactoryInterface::class, $sessionFactory);

        $session = $sessionFactory->createSession();

        foreach ($attributes as $name => $value) {
            $session->set($name, $value);
        }

        $session->save();

        $this->Client->getCookieJar()
            ->set(new Cookie($session->getName(), $session->getId()));
    }

    /**
     * @throws LogicException if the manager is not a Doctrine ORM EntityManager
     */
    protected function getEntityManager(): EntityManager
    {
        if (! $this->EntityManager instanceof EntityManager) {
            throw new LogicException(sprintf(
                'Expected instance of %s, got %s.',
                EntityManager::class,
                get_debug_type($this->EntityManager)
            ));
        }

        return $this->EntityManager;
    }

    /**
     * @throws LogicException if the entity has not been persisted yet
     */
    protected function idOf(IdentifiableEntityInterface $entity): int
    {
        return $entity->getId() ?? throw new LogicException(sprintf('%s has no id yet.', $entity::class));
    }

    /**
     * @template T of object
     * @param class-string<T> $entityClass
     * @return T
     *
     * @throws LogicException if the entity does not exist in the database
     */
    protected function findExisting(string $entityClass, int $id): object
    {
        return $this->getEntityManager()
            ->find($entityClass, $id)
            ?? throw new LogicException(sprintf('%s with id %d does not exist.', $entityClass, $id));
    }

    /**
     * Requests of the test client use their own EntityManager, so this one has to forget its
     * entities before it can see changes made by a request.
     *
     * @template T of object
     * @param class-string<T> $entityClass
     * @return T|null
     */
    protected function findFresh(string $entityClass, int $id): ?object
    {
        $this->getEntityManager()
            ->clear();

        return $this->getEntityManager()
            ->find($entityClass, $id);
    }

    /**
     * @throws LogicException if the account has no such sport
     */
    protected function findSportOf(Account $account, int $internalSportId): Sport
    {
        return $this->getEntityManager()
            ->getRepository(Sport::class)
            ->findInternalIdFor($internalSportId, $account)
            ?? throw new LogicException(sprintf(
                'Account "%s" has no sport with internal id %d.',
                $account->getUsername(),
                $internalSportId
            ));
    }

    /**
     * @throws LogicException if the plugin is not installed for the account
     */
    protected function findPluginOf(Account $account, string $key): Plugin
    {
        return $this->getEntityManager()
            ->getRepository(Plugin::class)
            ->findForAccountAndKey($account, $key)
            ?? throw new LogicException(sprintf(
                'Account "%s" has no plugin "%s".',
                $account->getUsername(),
                $key
            ));
    }

    /**
     * Reloads a fixture reference through the EntityManager instead of returning the fixture
     * reference proxy directly, to avoid "A new entity was found through the relationship ...
     * that was not configured to cascade persist operations for entity" errors.
     *
     * @template T of IdentifiableEntityInterface
     * @param class-string<T> $entityClass
     * @return T
     *
     * @throws LogicException if the referenced entity does not exist in the database
     */
    private function reloadFixtureReference(string $referenceName, string $entityClass): object
    {
        return $this->findExisting(
            $entityClass,
            $this->idOf($this->Fixtures->getReference($referenceName, $entityClass))
        );
    }

    protected function registerUniqueAccount(
        string $password = 'irrelevant-for-this-test',
        int $role = UserRole::ROLE_USER,
        bool $requiresActivation = false
    ): Account {
        $username = 'test_' . uniqid('', true);
        $account = new Account(1_700_000_000)
            ->setUsername($username)
            ->setMail($username . '@example.test')
            ->setRole($role);

        $passwordHasher = static::getContainer()->get('security.user_password_hasher');
        $this->assertInstanceOf(UserPasswordHasherInterface::class, $passwordHasher);
        $account->setPassword($passwordHasher->hashPassword($account, $password));

        $registration = static::getContainer()->get(Registration::class);
        $registration->setAccount($account);

        if ($requiresActivation) {
            $registration->requireAccountActivation();
        }

        return $this->findExisting(Account::class, $this->idOf($registration->registerAccount()));
    }

    protected function getDefaultAccount(): Account
    {
        return $this->reloadFixtureReference('account-default', Account::class);
    }

    protected function getDefaultAccountsRunningSport(): Sport
    {
        return $this->reloadFixtureReference('account-default.sport-running', Sport::class);
    }

    protected function getDefaultAccountsCyclingSport(): Sport
    {
        return $this->reloadFixtureReference('account-default.sport-cycling', Sport::class);
    }

    protected function getDefaultAccountsClothesType(): EquipmentType
    {
        return $this->reloadFixtureReference('account-default.equipment-type-clothes', EquipmentType::class);
    }

    protected function getEmptyAccount(): Account
    {
        return $this->reloadFixtureReference('account-empty', Account::class);
    }

    protected function getActivityForDefaultAccount(
        ?int $timestamp = null,
        float $duration = 3600,
        ?float $distance = null,
        ?Sport $sport = null
    ): Training {
        return new Training()
            ->setS($duration)
            ->setTime($timestamp ?: time())
            ->setDistance($distance)
            ->setSport($sport ?: $this->getDefaultAccountsRunningSport())
            ->setAccount($this->getDefaultAccount());
    }
}
