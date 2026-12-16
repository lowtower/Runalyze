<?php

declare(strict_types=1);

namespace Runalyze\Configuration;

use ArrayObject;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Configuration\Category\DataBrowser;
use Runalyze\Configuration\Category\Design;
use Runalyze\Parameter;
use Runalyze\Parameter\Boolean;
use Runalyze\Parameter\Integer;
use Runalyze\Parameter\Textline;
use Symfony\Component\Translation\Translator;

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
        $this->object = new Category_MockTester(new Translator('en'));
        $this->postBackup = $_POST;
        $_POST = [];
    }

    protected function tearDown(): void
    {
        $_POST = $this->postBackup;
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

    public function testValidatedValuesDoNotReadGlobalPostData(): void
    {
        $_POST = [
            'TEST' => '99',
            'SECOND' => 'global value',
            'FLAG' => '1',
        ];

        $this->object->rawHandle('TEST')->registerOnchangeFlag((string) ReloadFlag::TRAINING);
        $this->object->rawHandle('SECOND')->registerOnchangeFlag((string) ReloadFlag::DATA_BROWSER);

        $data = [
            'TEST' => 43,
            'SECOND' => 'request value',
            'FLAG' => false,
        ];
        $this->assertSame(ReloadFlag::TRAINING_AND_DATA_BROWSER, $this->object->updateFromValidatedValues($data));
        $this->assertSame(43, $this->object->test());
        $this->assertSame('request value', $this->object->Second()->value());
        $this->assertFalse($this->object->flag());

        $this->assertSame(ReloadFlag::NONE, $this->object->updateFromValidatedValues([]));
        $this->assertSame(43, $this->object->test());
        $this->assertSame('request value', $this->object->Second()->value());
        $this->assertFalse($this->object->flag());
        $this->assertSame('99', $_POST['TEST']);
    }

    public function testExplicitPersistenceReceivesOnlyChangedNormalizedValuesBeforeCallbacks(): void
    {
        /** @var ArrayObject<int, array{string, string, string}> $writes */
        $writes = new ArrayObject();
        $this->object->rawHandle('TEST')->registerOnchangeFlag((string) ReloadFlag::TRAINING);
        $processChange = function (Handle $handle) use ($writes): int {
            $this->assertSame([['key', 'TEST', '43']], $writes->getArrayCopy());
            $this->assertSame('TEST', $handle->key());

            return $handle->reloadFlag();
        };
        $persist = static function (string $category, string $key, string $value) use ($writes): void {
            $writes[] = [$category, $key, $value];
        };

        $data = [
            'TEST' => 43,
            'SECOND' => 'foobar',
        ];
        $this->assertSame(ReloadFlag::TRAINING, $this->object->updateFromValidatedValues($data, $persist, $processChange));
        $this->assertSame(ReloadFlag::NONE, $this->object->updateFromValidatedValues($data, $persist, $processChange));
        $this->assertSame([['key', 'TEST', '43']], $writes->getArrayCopy());
    }

    public function testValidatedValuesPersistInHandleOrderBeforeCallbacksWithoutReadingPost(): void
    {
        $_POST = [
            'SECOND' => 'global value',
            'FLAG' => '1',
        ];

        /** @var ArrayObject<int, array{string, string, string}> $writes */
        $writes = new ArrayObject();
        $this->object->rawHandle('TEST')->registerOnchangeFlag((string) ReloadFlag::TRAINING);
        $this->object->rawHandle('FLAG')->registerOnchangeFlag((string) ReloadFlag::DATA_BROWSER);
        $processChange = function (Handle $handle) use ($writes): int {
            if ($handle->key() === 'TEST') {
                $this->assertSame([['key', 'TEST', '43']], $writes->getArrayCopy());
                $this->assertTrue($this->object->flag());
            } else {
                $this->assertSame('FLAG', $handle->key());
                $this->assertSame([['key', 'TEST', '43'], ['key', 'FLAG', 'false']], $writes->getArrayCopy());
                $this->assertFalse($this->object->flag());
            }

            return $handle->reloadFlag();
        };
        $persist = static function (string $category, string $key, string $value) use ($writes): void {
            $writes[] = [$category, $key, $value];
        };

        $values = [
            'FLAG' => false,
            'TEST' => 43,
        ];
        $this->assertSame(ReloadFlag::TRAINING_AND_DATA_BROWSER, $this->object->updateFromValidatedValues($values, $persist, $processChange));
        $this->assertSame(43, $this->object->test());
        $this->assertSame('foobar', $this->object->Second()->value());
        $this->assertFalse($this->object->flag());
        $this->assertSame(ReloadFlag::NONE, $this->object->updateFromValidatedValues($values, $persist, $processChange));
        $this->assertSame([['key', 'TEST', '43'], ['key', 'FLAG', 'false']], $writes->getArrayCopy());
    }

    public function testDataBrowserRangeChangeEmitsDeclarativeCommands(): void
    {
        $category = new DataBrowser(new Translator('en'));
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
        $category = new Design(new Translator('en'));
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

    public function testValidatedValuesCanSetBooleanAndClearText(): void
    {
        $this->object->updateFromValidatedValues([
            'FLAG' => false,
        ]);
        $this->assertFalse($this->object->flag());

        $this->object->updateFromValidatedValues([
            'FLAG' => true,
            'SECOND' => '',
        ]);

        $this->assertTrue($this->object->flag());
        $this->assertSame('', $this->object->Second()->value());
        $this->assertSame(42, $this->object->test());
    }

    public function testValidatedValuesCombineOnlyChangedReloadFlags(): void
    {
        $this->object->rawHandle('TEST')->registerOnchangeFlag((string) ReloadFlag::DATA_BROWSER);
        $this->object->rawHandle('SECOND')->registerOnchangeFlag((string) ReloadFlag::TRAINING);
        $values = [
            'TEST' => 43,
            'SECOND' => 'changed',
        ];

        $this->assertSame(ReloadFlag::TRAINING_AND_DATA_BROWSER, $this->object->updateFromValidatedValues($values));
        $this->assertSame(ReloadFlag::NONE, $this->object->updateFromValidatedValues($values));
        $this->assertSame(ReloadFlag::DATA_BROWSER, $this->object->updateFromValidatedValues([
            'TEST' => 44,
        ]));
        $this->assertSame(44, $this->object->test());
        $this->assertSame('changed', $this->object->Second()->value());
    }
}
