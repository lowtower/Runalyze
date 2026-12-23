<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Config;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Security\Api\ApiAuthenticator;
use Runalyze\Bundle\CoreBundle\Services\AccountChecker;
use Runalyze\Bundle\CoreBundle\Services\Sha256SaltedEncoder;
use Symfony\Bundle\SecurityBundle\DependencyInjection\SecurityExtension;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class SecurityConfigurationTest extends TestCase
{
    private const string ACCOUNT_CHECKER = AccountChecker::class;

    /**
     * @var array<string, mixed>
     */
    private array $security;

    protected function setUp(): void
    {
        $this->security = $this->loadSecurityConfiguration();
    }

    /**
     * @return array<string, mixed>
     */
    private function loadSecurityConfiguration(string $environment = 'dev'): array
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new SecurityExtension());

        $loader = new PhpFileLoader(
            $container,
            new FileLocator(dirname(__DIR__, 3) . '/config/packages'),
            $environment
        );
        $loader->load('security.php');

        return array_replace_recursive([], ...$container->getExtensionConfig('security'));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function firewalls(): array
    {
        return $this->security['firewalls'];
    }

    private function resolveFirewall(string $path): string
    {
        foreach ($this->firewalls() as $name => $firewall) {
            if (! isset($firewall['pattern']) || preg_match('{' . $firewall['pattern'] . '}', $path) === 1) {
                return $name;
            }
        }

        $this->fail('No firewall matches ' . $path);
    }

    public function testOnlyTheLastFirewallHasNoPatternSoThatItDoesNotShadowTheOthers(): void
    {
        $firewallsWithoutPattern = array_keys(array_filter(
            $this->firewalls(),
            static fn (array $firewall): bool => ! isset($firewall['pattern'])
        ));

        $this->assertSame([array_key_last($this->firewalls())], $firewallsWithoutPattern);
    }

    #[DataProvider('pathsAndTheirFirewalls')]
    public function testRequestsAreHandledByTheExpectedFirewall(string $path, string $expectedFirewall): void
    {
        $this->assertSame($expectedFirewall, $this->resolveFirewall($path));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pathsAndTheirFirewalls(): iterable
    {
        yield 'activity import api' => ['/api/import/activity', 'externalapi'];
        yield 'api root' => ['/api/', 'externalapi'];
        yield 'installer' => ['/install', 'setup'];
        yield 'installer step' => ['/install/finish', 'setup'];
        yield 'updater' => ['/update', 'default'];
        yield 'update submission' => ['/update/start', 'default'];
        yield 'profiler' => ['/_profiler/abc123', 'dev'];
        yield 'web debug toolbar' => ['/_wdt/abc123', 'dev'];
        yield 'stylesheet' => ['/css/style.css', 'dev'];
        yield 'tools page' => ['/my/tools', 'default'];
        yield 'settings page' => ['/settings/account', 'default'];
        yield 'login page' => ['/login', 'default'];
        yield 'path that only contains api' => ['/my/api', 'default'];
    }

    public function testApiFirewallIsStatelessAndOnlyUsesTheApiAuthenticator(): void
    {
        $api = $this->firewalls()['externalapi'];

        $this->assertTrue($api['stateless']);
        $this->assertSame([ApiAuthenticator::class], $api['custom_authenticators']);
        $this->assertArrayNotHasKey('http_basic', $api);
    }

    public function testFirewallForUsersIsNotStateless(): void
    {
        $this->assertFalse($this->firewalls()['default']['stateless']);
    }

    public function testFirewallsWithoutSecurityDoNotRequireAProvider(): void
    {
        foreach (['dev', 'setup'] as $name) {
            $this->assertFalse($this->firewalls()[$name]['security'], $name);
        }
    }

    public function testApiFirewallAndUserFirewallRejectAccountsThatAreNotActivated(): void
    {
        $this->assertSame(self::ACCOUNT_CHECKER, $this->firewalls()['externalapi']['user_checker']);
        $this->assertSame(self::ACCOUNT_CHECKER, $this->firewalls()['default']['user_checker']);
    }

    public function testRememberMeCookiesAreInvalidatedWhenAuthenticationVersionChanges(): void
    {
        $this->assertSame(
            ['password', 'authenticationVersion'],
            $this->firewalls()['default']['remember_me']['signature_properties']
        );
    }

    public function testEveryFirewallWithAuthenticationUsesAnExistingProvider(): void
    {
        $providers = array_keys($this->security['providers']);

        foreach ($this->firewalls() as $name => $firewall) {
            if (($firewall['security'] ?? true) === false) {
                continue;
            }

            $this->assertContains($firewall['provider'], $providers, $name);
        }
    }

    public function testAccessControlRequiresLoggedInUserForTheApi(): void
    {
        $this->assertContains(
            [
                'path' => '^/api',
                'roles' => 'ROLE_USER',
            ],
            $this->security['access_control']
        );
    }

    public function testAdminsInheritTheRightsOfUsers(): void
    {
        $this->assertSame('ROLE_USER', $this->security['role_hierarchy']['ROLE_ADMIN']);
    }

    public function testAccountPasswordsUseModernHashingWithLegacyMigration(): void
    {
        $hashers = $this->security['password_hashers'];

        $this->assertSame('auto', $hashers[Account::class]['algorithm']);
        $this->assertSame(['legacy_sha256salted'], $hashers[Account::class]['migrate_from']);
        $this->assertSame(Sha256SaltedEncoder::class, $hashers['legacy_sha256salted']['id']);
    }

    #[TestWith(['dev'])]
    #[TestWith(['prod'])]
    #[TestWith(['test'])]
    #[TestWith(['test_empty'])]
    public function testPasswordHashingCostsAreLeftToTheFramework(string $environment): void
    {
        $this->assertSame(
            [
                'algorithm' => 'auto',
                'migrate_from' => ['legacy_sha256salted'],
            ],
            $this->loadSecurityConfiguration($environment)['password_hashers'][Account::class]
        );
    }
}
