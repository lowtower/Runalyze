<?php

declare(strict_types=1);

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Security\Api\ApiAuthenticator;
use Runalyze\Bundle\CoreBundle\Security\ImpersonationVoter;
use Runalyze\Bundle\CoreBundle\Services\AccountChecker;
use Runalyze\Bundle\CoreBundle\Services\Sha256SaltedEncoder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $containerConfigurator->extension('security', [
        // The administration area asks for the password again after this number of seconds.
        'recent_authentication_lifetime' => 1800,
        'password_hashers' => [
            // legacy hasher (sha256 + per-account salt): only used to verify
            // old hashes during login until each account has been migrated
            'legacy_sha256salted' => [
                'id' => Sha256SaltedEncoder::class,
            ],
            Account::class => [
                'algorithm' => 'auto',
                'migrate_from' => [
                    'legacy_sha256salted',
                ],
            ],
        ],
        'providers' => [
            'runalyzeuser' => [
                'entity' => [
                    'class' => Account::class,
                ],
            ],
        ],
        'firewalls' => [
            'dev' => [
                'pattern' => '^/(_profiler(/|$)|(_wdt|assets|build|css|images|js)/)',
                'security' => false,
            ],
            'setup' => [
                'pattern' => '^/install(/|$)',
                'security' => false,
            ],
            'externalapi' => [
                'pattern' => '^/api',
                'custom_authenticators' => [ApiAuthenticator::class],
                'provider' => 'runalyzeuser',
                'stateless' => true,
                'user_checker' => AccountChecker::class,
                'login_throttling' => [
                    'max_attempts' => 5,
                ],
            ],
            'default' => [
                'entry_point' => 'form_login',
                'http_basic' => null,
                'provider' => 'runalyzeuser',
                'switch_user' => [
                    'role' => ImpersonationVoter::IMPERSONATE,
                    'path' => 'switch_user',
                    'enable_csrf' => true,
                ],
                'user_checker' => AccountChecker::class,
                'user_checker_on_refresh' => true,
                'logout' => [
                    'path' => '/logout',
                    'target' => '/',
                ],
                'stateless' => false,
                'form_login' => [
                    'login_path' => 'login',
                    'check_path' => 'login_check',
                    'enable_csrf' => true,
                    'use_referer' => true,
                ],
                'login_throttling' => [
                    'max_attempts' => 5,
                ],
                'two_factor' => [
                    'auth_form_path' => '2fa_login',
                    'check_path' => '2fa_login_check',
                    'enable_csrf' => true,
                    'time_limit' => 600,
                ],
                'remember_me' => [
                    'secret' => '%app.secret%',
                    'signature_properties' => ['password', 'authenticationVersion'],
                    'lifetime' => 604800,
                    'path' => '/',
                    'secure' => $containerConfigurator->env() === 'prod' ? true : 'auto',
                    'httponly' => true,
                    'samesite' => 'lax',
                ],
            ],
        ],
        'role_hierarchy' => [
            'ROLE_ADMIN' => 'ROLE_USER',
        ],
        'access_control' => [
            [
                'path' => '^/api',
                'roles' => 'ROLE_USER',
            ],
        ],
    ]);
};
