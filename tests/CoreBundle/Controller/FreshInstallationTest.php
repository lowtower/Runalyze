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
    // test_empty can already contain the schema created by the test setup.
    #[WithEnvironmentVariable('DATABASE_PREFIX', 'fresh_install_')]
    #[WithEnvironmentVariable('UPDATE_DISABLED', 'no')]
    public function testInstallerChecksRequirementsBeforeTheAccountTableExists(): void
    {
        $client = self::createClient([
            'environment' => 'test_empty',
        ]);
        $client->request('GET', '/install');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.console-output', 'runalyze:install:check');
        self::assertSelectorExists('a[href="/install/start"]');
    }
}
