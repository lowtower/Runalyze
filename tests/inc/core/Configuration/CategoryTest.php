<?php

declare(strict_types=1);

namespace Runalyze\Configuration;

use ArrayObject;
use ConfigTab;
use ConfigTabGeneral;
use ConfigTabs;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Services\LegacyPluginOutputRenderer;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Configuration as LegacyConfiguration;
use Runalyze\Configuration\Category\General;
use Runalyze\Parameter;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Parameter\Boolean;
use Runalyze\Parameter\Integer;
use Runalyze\Parameter\Textline;
use RuntimeException;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Translation\Loader\ArrayLoader;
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

final class SettingsTabFixture extends ConfigTab
{
    public function __construct(
        private readonly string $tabKey
    ) {
        parent::__construct(new Translator('en'));
    }

    protected function setKeyAndTitle(): void
    {
        $this->key = $this->tabKey;
        $this->title = $this->tabKey;
    }

    public function setFieldsetsAndFields(): void {}

    /**
     * @param array<string, mixed>|null $postData
     */
    public function parsePostData(?array $postData = null): int
    {
        ConfigTabs::addMessage('<p class="info">Saved ' . $this->tabKey . '</p>');

        return ReloadFlag::TRAINING;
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

    #[Group('dependsOnOldDatabase')]
    public function testLegacyTabsPreserveSelectionSubmissionAndMessageIsolation(): void
    {
        $tabs = new ConfigTabs(new Translator('en'));
        $tabs->addDefaultTab(new SettingsTabFixture('general'));
        $tabs->addTab(new SettingsTabFixture('plugins'));

        $renderer = new LegacyPluginOutputRenderer();
        $render = static fn (string $key, bool $submitted, bool $showContainer): Crawler => new Crawler((string) $renderer->render(static function () use ($tabs, $key, $submitted, $showContainer): void {
            $tabs->display($key, $submitted, $showContainer);
        })->getContent());

        $default = $render('', false, true);
        $this->assertCount(1, $default->filter('#config-tabs form#general'));
        $this->assertCount(0, $default->filter('#submit-info'));

        $submitted = $render('plugins', true, true);
        $this->assertCount(1, $submitted->filter('#config-tabs form#plugins'));
        $this->assertSame('Saved plugins', $submitted->filter('#submit-info .info')->text());
        $this->assertCount(1, $submitted->filter('template[data-runalyze-command="reload-training"]'));
        $this->assertCount(0, $submitted->filter('form#general'));

        $next = $render('general', true, false);
        $this->assertCount(1, $next->filter('form#general'));
        $this->assertCount(0, $next->filter('#config-tabs'));
        $this->assertSame('Saved general', $next->filter('#submit-info .info')->text());
        $this->assertCount(1, $next->filter('#submit-info .info'));

        $unknown = $render('unknown', true, true);
        $this->assertCount(1, $unknown->filter('#config-tabs'));
        $this->assertCount(0, $unknown->filter('form'));
        $this->assertCount(0, $unknown->filter('#submit-info'));
        $this->assertCount(0, $unknown->filter('template[data-runalyze-command]'));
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

    public function testExplicitPostDataDoesNotReadGlobalPostData(): void
    {
        $_POST = [
            'TEST' => '99',
            'SECOND' => 'global value',
            'FLAG' => '1',
        ];

        $this->object->rawHandle('TEST')->registerOnchangeFlag((string) ReloadFlag::TRAINING);
        $this->object->rawHandle('SECOND')->registerOnchangeFlag((string) ReloadFlag::DATA_BROWSER);

        $data = [
            'TEST' => '43',
            'SECOND' => 'request value',
            'FLAG_sent' => '1',
        ];
        $this->assertSame(ReloadFlag::TRAINING_AND_DATA_BROWSER, $this->object->updateFromPost($data));
        $this->assertSame(43, $this->object->test());
        $this->assertSame('request value', $this->object->Second()->value());
        $this->assertFalse($this->object->flag());

        $this->assertSame(ReloadFlag::NONE, $this->object->updateFromPost([]));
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
        $this->object->rawHandle('TEST')->registerOnchangeEvent(function () use ($writes): void {
            $this->assertSame([['key', 'TEST', '43']], $writes->getArrayCopy());
        });
        $persist = static function (string $category, string $key, string $value) use ($writes): void {
            $writes[] = [$category, $key, $value];
        };

        $data = [
            'TEST' => '43',
            'SECOND' => 'foobar',
        ];
        $this->assertSame(ReloadFlag::TRAINING, $this->object->updateFromPost($data, $persist));
        $this->assertSame(ReloadFlag::NONE, $this->object->updateFromPost($data, $persist));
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
        $this->object->rawHandle('TEST')->registerOnchangeEvent(function () use ($writes): void {
            $this->assertSame([['key', 'TEST', '43']], $writes->getArrayCopy());
            $this->assertTrue($this->object->flag());
        });
        $persist = static function (string $category, string $key, string $value) use ($writes): void {
            $writes[] = [$category, $key, $value];
        };

        $values = [
            'FLAG' => false,
            'TEST' => 43,
        ];
        $this->assertSame(ReloadFlag::TRAINING_AND_DATA_BROWSER, $this->object->updateFromValidatedValues($values, $persist));
        $this->assertSame(43, $this->object->test());
        $this->assertSame('foobar', $this->object->Second()->value());
        $this->assertFalse($this->object->flag());
        $this->assertSame(ReloadFlag::NONE, $this->object->updateFromValidatedValues($values, $persist));
        $this->assertSame([['key', 'TEST', '43'], ['key', 'FLAG', 'false']], $writes->getArrayCopy());
    }

    #[Group('dependsOnOldDatabase')]
    public function testGeneralSettingsRunCallbacksOnlyAfterAllCategoriesHaveBeenPersisted(): void
    {
        LegacyConfiguration::withIsolatedState(function (): void {
            ConfigTabs::withMessageScope(function (): string {
                /** @var ArrayObject<int, array{string, string, string}> $writes */
                $writes = new ArrayObject();
                $tab = new ConfigTabGeneral(new Translator('en'), persist: function (string $category, string $key, string $value) use ($writes): void {
                    $this->assertSame([], ConfigTabs::messages());
                    $writes[] = [$category, $key, $value];
                });

                $settings = [
                    'PLZ' => 'Berlin, de',
                    'DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::IMPERIAL,
                ];
                $this->assertSame(ReloadFlag::ALL, $tab->applyValidatedSettings($settings));
                $this->assertSame([
                    ['general', 'DISTANCE_UNIT_SYSTEM', DistanceUnitSystem::IMPERIAL],
                    ['activity-form', 'PLZ', 'Berlin, de'],
                ], $writes->getArrayCopy());
                $this->assertCount(1, ConfigTabs::messages());
                $this->assertStringContainsString('sports configuration', ConfigTabs::messages()[0]);

                $this->assertSame(ReloadFlag::NONE, $tab->applyValidatedSettings($settings));
                $this->assertCount(2, $writes);
                $this->assertCount(1, ConfigTabs::messages());

                return '';
            });
        });
    }

    #[Group('dependsOnOldDatabase')]
    public function testGeneralSettingsDoNotRunDeferredCallbacksWhenPersistenceFails(): void
    {
        LegacyConfiguration::withIsolatedState(function (): void {
            ConfigTabs::withMessageScope(function (): string {
                $tab = new ConfigTabGeneral(new Translator('en'), persist: static function (string $category, string $key, string $value): void {
                    if ($category === 'activity-form') {
                        throw new RuntimeException('Persistence failed');
                    }
                });

                try {
                    $tab->applyValidatedSettings([
                        'DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::IMPERIAL,
                        'PLZ' => 'Berlin, de',
                    ]);
                    $this->fail('The exception must propagate.');
                } catch (RuntimeException $runtimeException) {
                    $this->assertSame('Persistence failed', $runtimeException->getMessage());
                }

                $this->assertSame([], ConfigTabs::messages());

                return '';
            });
        });
    }

    public function testDistanceUnitChangeUsesTheCategoryTranslator(): void
    {
        $translator = new Translator('en');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', [
            'sports configuration' => 'Translated sports settings',
        ], 'en');

        $general = new General($translator);

        $messages = ConfigTabs::withMessageScope(function () use ($general): string {
            $this->assertSame(ReloadFlag::ALL, $general->updateFromPost([
                'DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::IMPERIAL,
            ]));
            $this->assertTrue($general->distanceUnitSystem()->isImperial());
            $this->assertSame(ReloadFlag::NONE, $general->updateFromPost([
                'DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::IMPERIAL,
            ]));
            $this->assertCount(1, ConfigTabs::messages());

            return implode('', ConfigTabs::messages());
        });

        $this->assertStringContainsString('Translated sports settings', $messages);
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
