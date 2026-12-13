<?php

declare(strict_types=1);

namespace Runalyze\Configuration;

use ConfigTabs;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Configuration as LegacyConfiguration;
use Runalyze\Parameter;
use Runalyze\Parameter\Boolean;
use Runalyze\Parameter\Integer;
use Runalyze\Parameter\Textline;
use RuntimeException;

final class Category_MockTester extends Category
{
    protected function key(): string
    {
        return 'key';
    }

    protected function createHandles(): void
    {
        $this->addHandle(new Handle('TEST', new Integer(42)));
        $this->addHandle(new Handle('SECOND', new Textline('foobar')));
        $this->addHandle(new Handle('FLAG', new Boolean(true)));
    }

    public function test(): mixed
    {
        return $this->get('TEST');
    }

    public function Second(): Parameter
    {
        return $this->object('SECOND');
    }

    public function flag(): bool
    {
        return $this->get('FLAG');
    }

    public function rawObject(string $key): Parameter
    {
        return $this->object($key);
    }

    public function rawHandle(string $key): Handle
    {
        return $this->handle($key);
    }
}

#[Group('default')]
final class CategoryTest extends TestCase
{
    private Category_MockTester $object;

    /**
     * @var array<string, mixed>
     */
    private array $postBackup;

    protected function setUp(): void
    {
        $this->object = new Category_MockTester();
        $this->postBackup = $_POST;
        $_POST = [];
    }

    protected function tearDown(): void
    {
        $_POST = $this->postBackup;
    }

    public function testSettingsMessagesAreIsolatedAcrossNestedRenderingAndExceptions(): void
    {
        ConfigTabs::withMessageScope(function (): string {
            $this->assertSame([], ConfigTabs::messages());
            ConfigTabs::addMessage('Outer message');

            $result = ConfigTabs::withMessageScope(function (): string {
                $this->assertSame([], ConfigTabs::messages());
                ConfigTabs::addMessage('Inner message');

                return implode('', ConfigTabs::messages());
            });
            $this->assertSame('Inner message', $result);
            $this->assertSame(['Outer message'], ConfigTabs::messages());

            try {
                ConfigTabs::withMessageScope(static function (): string {
                    ConfigTabs::addMessage('Failed message');
                    throw new RuntimeException('Rendering failed');
                });
                $this->fail('The exception must propagate.');
            } catch (RuntimeException $runtimeException) {
                $this->assertSame('Rendering failed', $runtimeException->getMessage());
            }

            $this->assertSame(['Outer message'], ConfigTabs::messages());

            return '';
        });

        ConfigTabs::withMessageScope(function (): string {
            $this->assertSame([], ConfigTabs::messages());

            return '';
        });
    }

    public function testAccessReturnsDefaultValuesAndAllowsUpdatingThem(): void
    {
        $this->assertSame(42, $this->object->test());
        $this->assertSame('foobar', $this->object->Second()->value());

        $this->object->Second()
            ->set('test');

        $this->assertSame('test', $this->object->Second()->value());
    }

    public function testKeysReturnsAllRegisteredHandleKeysInDeclarationOrder(): void
    {
        $this->assertSame(['TEST', 'SECOND', 'FLAG'], $this->object->keys());
    }

    public function testObjectThrowsExceptionForUnknownKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->object->rawObject('UNKNOWN_KEY');
    }

    public function testHandleThrowsExceptionForUnknownKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->object->rawHandle('UNKNOWN_KEY');
    }

    public function testDefaultFieldsetImplementationReturnsNull(): void
    {
        $this->assertNull($this->object->Fieldset());
    }

    public function testSetValuesUpdatesRegisteredHandleFromString(): void
    {
        $this->object->setValues([
            'SECOND' => 'updated value',
        ]);

        $this->assertSame('updated value', $this->object->Second()->value());
    }

    public function testSetValuesIgnoresUnknownKeys(): void
    {
        $this->object->setValues([
            'UNKNOWN_KEY' => 'irrelevant',
        ]);

        $this->assertSame('foobar', $this->object->Second()->value());
    }

    public function testUpdateFromPostSetsBooleanToTrueWhenCheckboxIsPresent(): void
    {
        $_POST = [
            'FLAG' => '1',
            'FLAG_sent' => '1',
        ];

        $this->object->updateFromPost();

        $this->assertTrue($this->object->flag());
    }

    public function testUpdateFromPostSetsBooleanToFalseWhenCheckboxIsAbsentButFormWasSent(): void
    {
        $_POST = [
            'FLAG_sent' => '1',
        ];

        $this->object->updateFromPost();

        $this->assertFalse($this->object->flag());
    }

    public function testUpdateFromPostUpdatesTextValueWhenKeyIsPresent(): void
    {
        $_POST = [
            'SECOND' => 'from post',
        ];

        $this->object->updateFromPost();

        $this->assertSame('from post', $this->object->Second()->value());
    }

    public function testUpdateFromPostCombinesOnlyChangedFlags(): void
    {
        $this->object->rawHandle('TEST')->registerOnchangeFlag((string) ReloadFlag::DATA_BROWSER);
        $this->object->rawHandle('SECOND')->registerOnchangeFlag((string) ReloadFlag::TRAINING);
        $_POST = [
            'TEST' => '43',
            'SECOND' => 'changed',
        ];

        $this->assertSame(ReloadFlag::TRAINING_AND_DATA_BROWSER, $this->object->updateFromPost());
        $this->assertSame(ReloadFlag::NONE, $this->object->updateFromPost());

        $_POST = [
            'TEST' => '44',
        ];

        $this->assertSame(ReloadFlag::DATA_BROWSER, $this->object->updateFromPost());
    }

    public function testUpdateFromPostLeavesValuesUnchangedWhenKeyIsMissing(): void
    {
        $_POST = [];

        $this->object->updateFromPost();

        $this->assertSame(42, $this->object->test());
        $this->assertSame('foobar', $this->object->Second()->value());
    }

    public function testDataBrowserRangeChangeEmitsDeclarativeCommands(): void
    {
        $category = LegacyConfiguration::DataBrowser();
        $previous = $category->mode()->value();

        try {
            $this->expectOutputString('<template data-runalyze-command="change-data-browser-range" data-runalyze-range="month"></template><template data-runalyze-command="change-data-browser-range" data-runalyze-range="week"></template>');

            $category->setValues([
                'DB_DISPLAY_MODE' => 'month',
            ]);
            $category->showNewTimerangeInDB();
            $category->setValues([
                'DB_DISPLAY_MODE' => 'week',
            ]);
            $category->showNewTimerangeInDB();
        } finally {
            $category->setValues([
                'DB_DISPLAY_MODE' => $previous,
            ]);
        }
    }

    public function testBackgroundImageChangeEscapesTheDeclarativePath(): void
    {
        $category = LegacyConfiguration::Design();
        $previous = basename($category->backgroundImage());

        try {
            $category->setValues([
                'DESIGN_BG_FILE' => 'A & "B".png',
            ]);
            $this->expectOutputString('<template data-runalyze-command="set-background-image" data-runalyze-background="assets/v2.x/img/backgrounds/A &amp; &quot;B&quot;.png"></template>');

            $category->setBackgroundImageToBody();
        } finally {
            $category->setValues([
                'DESIGN_BG_FILE' => $previous,
            ]);
        }
    }

    public function testUpdateFromPostFallsBackToEmptyStringWhenOnlySentMarkerIsPresent(): void
    {
        $_POST = [
            'SECOND_sent' => '1',
        ];

        $this->object->updateFromPost();

        $this->assertSame('', $this->object->Second()->value());
    }
}
