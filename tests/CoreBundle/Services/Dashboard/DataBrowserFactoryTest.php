<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Dashboard;

use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfigurationLoader;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Dashboard\DataBrowserFactory;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class DataBrowserFactoryTest extends TestCase
{
    public function testUnpersistedAccountIsRejectedBeforeLoadingConfiguration(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->never())->method('fetchAllAssociative');
        $configurationManager = $this->createMock(ConfigurationManager::class);
        $configurationManager->expects($this->never())->method('getList');

        $translator = new FakeTranslator();
        $factory = new DataBrowserFactory(
            $connection,
            new DatasetConfigurationLoader($connection, $translator, 'custom_'),
            $configurationManager,
            $translator,
            'custom_'
        );

        $this->expectException(InvalidArgumentException::class);
        $factory->create(new Account(), []);
    }
}
