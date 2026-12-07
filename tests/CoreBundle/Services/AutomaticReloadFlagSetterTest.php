<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\Bundle\CoreBundle\Services\AutomaticReloadFlagSetter;
use Runalyze\Bundle\CoreBundle\Twig\AutomaticReloadFlagExtension;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBag;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class AutomaticReloadFlagSetterTest extends \PHPUnit\Framework\TestCase
{
    protected FlashBag $FlashBag;

    protected AutomaticReloadFlagSetter $FlagSetter;

    protected function setUp(): void
    {
        $this->FlashBag = new FlashBag();

        $session = new Session(new MockArraySessionStorage(), null, $this->FlashBag);

        $request = new Request();
        $request->setSession($session);

        $requestStack = new RequestStack([$request]);

        $this->FlagSetter = new AutomaticReloadFlagSetter($requestStack);
    }

    #[DataProvider('reloadCommands')]
    public function testReloadCommandConsumesFlag(int $flag, string $command): void
    {
        $this->FlagSetter->set($flag);
        $extension = new AutomaticReloadFlagExtension();

        $this->assertSame('<template data-runalyze-command="' . $command . '"></template>', $extension->automaticReloadCommand($this->FlashBag));
        $this->assertSame('', $extension->automaticReloadCommand($this->FlashBag));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function reloadCommands(): iterable
    {
        yield 'data browser' => [AutomaticReloadFlagSetter::FLAG_DATA_BROWSER, 'reload-data-browser'];
        yield 'training' => [AutomaticReloadFlagSetter::FLAG_TRAINING, 'reload-training'];
        yield 'data browser and training' => [AutomaticReloadFlagSetter::FLAG_TRAINING_AND_DATA_BROWSER, 'reload-data-browser-and-training'];
        yield 'plugins' => [AutomaticReloadFlagSetter::FLAG_PLUGINS, 'reload-plugins'];
        yield 'all' => [AutomaticReloadFlagSetter::FLAG_ALL, 'reload-content'];
        yield 'page' => [AutomaticReloadFlagSetter::FLAG_PAGE, 'reload-page'];
    }

    public function testInvalidReloadCommandIsConsumedWithoutMarkup(): void
    {
        $this->FlashBag->set(AutomaticReloadFlagSetter::FLASH_BAG_KEY, 'invalid');
        $extension = new AutomaticReloadFlagExtension();

        $this->assertSame('', $extension->automaticReloadCommand($this->FlashBag));
        $this->assertSame([], $this->FlashBag->peek(AutomaticReloadFlagSetter::FLASH_BAG_KEY));
    }

    public function testThatValueIsSetIntoFlashBag(): void
    {
        $this->assertEquals([], $this->FlashBag->get(AutomaticReloadFlagSetter::FLASH_BAG_KEY));

        $this->FlagSetter->set(AutomaticReloadFlagSetter::FLAG_TRAINING);

        $this->assertEquals([AutomaticReloadFlagSetter::FLAG_TRAINING], $this->FlashBag->get(AutomaticReloadFlagSetter::FLASH_BAG_KEY));
    }

    public function testThatAddingLowerFlagsDoesNotChangeFlag(): void
    {
        $this->assertSame(AutomaticReloadFlagSetter::FLAG_ALL, $this->FlagSetter->set(AutomaticReloadFlagSetter::FLAG_ALL));
        $this->assertSame(AutomaticReloadFlagSetter::FLAG_ALL, $this->FlagSetter->set(AutomaticReloadFlagSetter::FLAG_PLUGINS));
        $this->assertSame(AutomaticReloadFlagSetter::FLAG_ALL, $this->FlagSetter->set(AutomaticReloadFlagSetter::FLAG_TRAINING_AND_DATA_BROWSER));
        $this->assertSame(AutomaticReloadFlagSetter::FLAG_ALL, $this->FlagSetter->set(AutomaticReloadFlagSetter::FLAG_TRAINING));
        $this->assertSame(AutomaticReloadFlagSetter::FLAG_ALL, $this->FlagSetter->set(AutomaticReloadFlagSetter::FLAG_DATA_BROWSER));
        $this->assertSame(AutomaticReloadFlagSetter::FLAG_PAGE, $this->FlagSetter->set(AutomaticReloadFlagSetter::FLAG_PAGE));
    }

    public function testThatPluginAndDataBrowserWillBecomeAll(): void
    {
        $this->assertSame(AutomaticReloadFlagSetter::FLAG_PLUGINS, $this->FlagSetter->set(AutomaticReloadFlagSetter::FLAG_PLUGINS));
        $this->assertSame(AutomaticReloadFlagSetter::FLAG_ALL, $this->FlagSetter->set(AutomaticReloadFlagSetter::FLAG_DATA_BROWSER));
    }

    public function testThatTrainingAndDataBrowserWillBeMerged(): void
    {
        $this->assertSame(AutomaticReloadFlagSetter::FLAG_TRAINING, $this->FlagSetter->set(AutomaticReloadFlagSetter::FLAG_TRAINING));
        $this->assertSame(AutomaticReloadFlagSetter::FLAG_TRAINING_AND_DATA_BROWSER, $this->FlagSetter->set(AutomaticReloadFlagSetter::FLAG_DATA_BROWSER));
    }
}
