<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Services\AutomaticReloadFlagSetter;
use Runalyze\Bundle\CoreBundle\Services\ReloadCommand;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Bundle\CoreBundle\Twig\AutomaticReloadFlagExtension;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBag;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

#[Group('default')]
final class AutomaticReloadFlagSetterTest extends TestCase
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

        $this->assertSame('<template data-runalyze-command="' . $command . '"></template>', (string) $extension->automaticReloadCommand($this->FlashBag));
        $this->assertSame('', (string) $extension->automaticReloadCommand($this->FlashBag));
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

    public function testImmediateReloadCommandsDoNotRetainPluginTargets(): void
    {
        $this->assertSame('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="42"></template>', (string) ReloadCommand::render(ReloadFlag::PLUGINS, 42));
        $this->assertSame('<template data-runalyze-command="reload-content"></template>', (string) ReloadCommand::render(ReloadFlag::ALL, 42));
        $this->assertSame('<template data-runalyze-command="reload-plugins"></template>', (string) ReloadCommand::render(ReloadFlag::PLUGINS));
        $this->assertSame('', (string) ReloadCommand::render(ReloadFlag::NONE));
    }

    public function testInvalidReloadCommandIsConsumedWithoutMarkup(): void
    {
        $this->FlashBag->set(AutomaticReloadFlagSetter::FLASH_BAG_KEY, 'invalid');
        $extension = new AutomaticReloadFlagExtension();

        $this->assertSame('', (string) $extension->automaticReloadCommand($this->FlashBag));
        $this->assertSame([], $this->FlashBag->peek(AutomaticReloadFlagSetter::FLASH_BAG_KEY));
    }

    #[DataProvider('flagCombinations')]
    public function testCombinesAllReloadFlags(int $first, int $second, int $expected): void
    {
        $this->assertSame($first, $this->FlagSetter->set($first));
        $this->assertSame($expected, $this->FlagSetter->set($second));
        $this->assertSame([(string) $expected], $this->FlashBag->get(AutomaticReloadFlagSetter::FLASH_BAG_KEY));
        $this->assertSame($expected, ReloadFlag::combine($first, $second));
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function flagCombinations(): iterable
    {
        $expected = [
            [0, 1, 2, 3, 4, 5, 6],
            [1, 1, 3, 3, 5, 5, 6],
            [2, 3, 2, 3, 5, 5, 6],
            [3, 3, 3, 3, 5, 5, 6],
            [4, 5, 5, 5, 4, 5, 6],
            [5, 5, 5, 5, 5, 5, 6],
            [6, 6, 6, 6, 6, 6, 6],
        ];

        foreach ($expected as $first => $row) {
            foreach ($row as $second => $result) {
                yield sprintf('%d + %d', $first, $second) => [$first, $second, $result];
            }
        }
    }

    public function testCombiningSuccessiveRequestsDoesNotLoseRequiredReloads(): void
    {
        $this->FlagSetter->set(ReloadFlag::TRAINING);
        $this->FlagSetter->set(ReloadFlag::PLUGINS);
        $this->assertSame(ReloadFlag::ALL, $this->FlagSetter->set(ReloadFlag::DATA_BROWSER));

        $this->assertSame('<template data-runalyze-command="reload-content"></template>', (string) new AutomaticReloadFlagExtension()->automaticReloadCommand($this->FlashBag));
    }

    public function testSettingFlagWithoutSessionThrows(): void
    {
        $this->expectException(SessionNotFoundException::class);

        new AutomaticReloadFlagSetter(new RequestStack())->set(ReloadFlag::TRAINING);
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
