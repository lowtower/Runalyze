<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
#[Group('requiresClient')]
final class FreshInstallationTest extends WebTestCase
{
    // An interrupted test run can leave tables in the test_empty database.
    #[WithEnvironmentVariable('DATABASE_PREFIX', 'fresh_install_')]
    #[WithEnvironmentVariable('UPDATE_DISABLED', 'no')]
    #[WithEnvironmentVariable('INSTALL_SETUP_SECRET_FILE', '')]
    public function testInstallerShowsFirstAdministratorFormBeforeTheAccountTableExists(): void
    {
        $setupSecretFile = (string) tempnam(sys_get_temp_dir(), 'runalyze-setup-');
        file_put_contents($setupSecretFile, 'fixture-setup-key-00000000000000000000');
        $_ENV['INSTALL_SETUP_SECRET_FILE'] = $setupSecretFile;

        try {
            $client = self::createClient([
                'environment' => 'test_empty',
            ]);
            $client->request('GET', '/install');

            self::assertResponseIsSuccessful();
            self::assertSelectorExists('form[action="/install/start"]');
            self::assertSelectorExists('input[name="first_administrator[setupSecret]"]');
            self::assertSelectorExists('input[name="first_administrator[username]"]');
        } finally {
            unlink($setupSecretFile);
        }
    }

    #[WithEnvironmentVariable('DATABASE_PREFIX', 'fresh_install_')]
    #[WithEnvironmentVariable('UPDATE_DISABLED', 'no')]
    #[WithEnvironmentVariable('USER_CAN_REGISTER', 'true')]
    #[WithEnvironmentVariable('INSTALL_SETUP_SECRET_FILE', '')]
    public function testPublicRegistrationWaitsForTheFirstAdministrator(): void
    {
        $setupSecretFile = (string) tempnam(sys_get_temp_dir(), 'runalyze-setup-');
        file_put_contents($setupSecretFile, 'fixture-setup-key-00000000000000000000');
        $_ENV['INSTALL_SETUP_SECRET_FILE'] = $setupSecretFile;

        try {
            $client = self::createClient([
                'environment' => 'test_empty',
            ]);
            $client->request('GET', '/en/register');

            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('p.error', 'Registrations are currently disabled.');
            self::assertSelectorNotExists('input[type="submit"][name="submit"]');
        } finally {
            unlink($setupSecretFile);
        }
    }
}
