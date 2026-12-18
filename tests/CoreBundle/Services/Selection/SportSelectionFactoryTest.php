<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Selection;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Selection\SportSelectionFactory;
use Runalyze\Tests\Fake\FakeTranslator;
use RuntimeException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class SportSelectionFactoryTest extends TestCase
{
    private function createFactory(): SportSelectionFactory
    {
        $sport = $this->createStub(Sport::class);
        $sport->method('getId')->willReturn(1);
        $sport->method('getName')->willReturn('All');

        $repository = $this->createStub(SportRepository::class);
        $repository->method('findAllFor')->willReturn([$sport]);

        $configuration = new RunalyzeConfigurationList(new FakeTranslator(), [
            'general.RUNNINGSPORT' => 1,
        ]);

        $configurationManager = $this->createStub(ConfigurationManager::class);
        $configurationManager->method('getList')->willReturn($configuration);

        $translator = new Translator('de');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', [
            'All' => 'Alle',
        ], 'de');

        return new SportSelectionFactory($repository, $configurationManager, new TokenStorage(), $translator);
    }

    public function testOnlyTheAllOptionIsTranslated(): void
    {
        $factory = $this->createFactory();

        $selection = $factory->getSelection(SportSelectionFactory::ALL, account: new Account(1_700_000_000));

        $this->assertSame([
            SportSelectionFactory::ALL => 'Alle',
            1 => 'All',
        ], $selection->getList());
        $this->assertSame('Alle', $selection->getCurrentLabel());

        $selection->setCurrentKey('1');
        $this->assertSame('All', $selection->getCurrentLabel());
    }

    public function testSelectionWithoutAllOptionPreservesTheSportName(): void
    {
        $factory = $this->createFactory();

        $selection = $factory->getSelection('1', false, new Account(1_700_000_000));

        $this->assertSame([
            1 => 'All',
        ], $selection->getList());
        $this->assertSame('All', $selection->getCurrentLabel());
    }

    public function testUnknownSelectionFallsBackToConfiguredRunningSport(): void
    {
        $factory = $this->createFactory();

        $selection = $factory->getSelection('unknown', account: new Account(1_700_000_000));

        $this->assertSame('1', $selection->getCurrentKey());
        $this->assertSame('All', $selection->getCurrentLabel());
    }

    public function testSelectionRequiresAnAccount(): void
    {
        $factory = $this->createFactory();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Sport selection can only be collected if the user is known.');

        $factory->getSelection();
    }
}
