<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Repository;

use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Entity\PluginConf;
use Runalyze\Bundle\CoreBundle\Repository\PluginConfRepository;
use Runalyze\Bundle\CoreBundle\Services\DoctrinePluginConfigurationStorage;
use Runalyze\Bundle\CoreBundle\Services\PluginConfigurationStorageInterface;

#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class PluginConfRepositoryTest extends AbstractRepositoryTestCase
{
    private PluginConfRepository $repository;

    private Plugin $plugin;

    private int $pluginId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = $this->getEntityManager()->getRepository(PluginConf::class);

        $this->plugin = new Plugin()
            ->setAccount($this->getEmptyAccount())
            ->setKey('PluginConfRepositoryTest')
            ->setType(Plugin::TYPE_STAT);

        $this->getEntityManager()->persist($this->plugin);
        $this->getEntityManager()->flush();
        $pluginId = $this->plugin->getId();
        $this->assertNotNull($pluginId);
        $this->pluginId = $pluginId;
    }

    public function testDoctrineAndContainerResolveTheSameRepository(): void
    {
        $this->assertSame($this->repository, self::getContainer()->get(PluginConfRepository::class));
    }

    public function testFindValuesForPluginsGroupsValuesByPluginId(): void
    {
        $this->repository->save(
            new PluginConf()
                ->setPlugin($this->plugin)
                ->setConfig('first')
                ->setValue('one')
        );
        $this->repository->save(
            new PluginConf()
                ->setPlugin($this->plugin)
                ->setConfig('second')
                ->setValue('two')
        );

        $this->assertSame([
            $this->pluginId => [
                'first' => 'one',
                'second' => 'two',
            ],
        ], $this->repository->findValuesForPlugins([$this->pluginId]));
    }

    public function testFindValuesForPluginsReturnsEmptyArrayWithoutPluginIds(): void
    {
        $this->assertSame([], $this->repository->findValuesForPlugins([]));
    }

    public function testDoctrineStorageInsertsUpdatesAndLoadsValues(): void
    {
        $storage = self::getContainer()->get(PluginConfigurationStorageInterface::class);
        $this->assertSame(self::getContainer()->get(DoctrinePluginConfigurationStorage::class), $storage);

        $storage->insert($this->pluginId, 'setting', 'initial');
        $storage->update($this->pluginId, 'setting', 'updated');

        $this->assertSame([
            $this->pluginId => [
                'setting' => 'updated',
            ],
        ], $storage->loadForPlugins([$this->pluginId]));
    }

    public function testDoctrineStorageUpdatesOnlyExistingValuesOfTheRequestedPlugin(): void
    {
        $otherPlugin = new Plugin()
            ->setAccount($this->getDefaultAccount())
            ->setKey('PluginConfRepositoryTest')
            ->setType(Plugin::TYPE_STAT);
        $this->getEntityManager()->persist($otherPlugin);
        $this->getEntityManager()->flush();
        $otherPluginId = $otherPlugin->getId();
        $this->assertNotNull($otherPluginId);

        $storage = self::getContainer()->get(PluginConfigurationStorageInterface::class);
        $storage->insert($this->pluginId, 'setting', 'initial');
        $storage->insert($otherPluginId, 'setting', 'other');
        $storage->update($this->pluginId, 'setting', 'updated');
        $storage->update($this->pluginId, 'missing', 'ignored');

        $this->assertSame([
            $this->pluginId => [
                'setting' => 'updated',
            ],
        ], $storage->loadForPlugins([$this->pluginId]));
        $this->assertSame([
            $otherPluginId => [
                'setting' => 'other',
            ],
        ], $storage->loadForPlugins([$otherPluginId]));
    }

    public function testFindForPluginAndKeyReturnsMatchingConfiguration(): void
    {
        $configuration = new PluginConf()
            ->setPlugin($this->plugin)
            ->setConfig('setting')
            ->setValue('enabled');
        $this->repository->save($configuration);

        $this->assertSame(
            $configuration,
            $this->repository->findForPluginAndKey($this->pluginId, 'setting')
        );
    }

    public function testDoctrineStorageChangesValuesBasedOnTheStoredOne(): void
    {
        $storage = new DoctrinePluginConfigurationStorage($this->getEntityManager(), $this->repository);
        $append = static fn (string $value): string => $value . 'x';

        $storage->changeValue($this->plugin, 'marks', $append);
        $storage->changeValue($this->plugin, 'marks', $append);

        $this->assertSame('xx', $this->repository->findForPluginAndKey($this->pluginId, 'marks')?->getValue());
    }
}
