<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;

#[Group('default')]
final class AjaxTest extends TestCase
{
    public function testTablesorterHelperEmitsEscapedDeclarativeSelector(): void
    {
        $this->expectOutputString('<template data-runalyze-tablesorter-selector="table[data-name=&quot;A &amp; B&quot;]:first"></template>');

        Ajax::createTablesorterFor('table[data-name="A & B"]:first');
    }

    public function testTablesorterPagerHelperEmitsEscapedTargetWithoutInlineScript(): void
    {
        $markup = Ajax::getTablesorterWithPagerFor('table[data-name="A & B"]:first');

        $this->assertStringContainsString('data-runalyze-tablesorter-target="table[data-name=&quot;A &amp; B&quot;]:first"', $markup);
        $this->assertStringContainsString('class="pagedisplay"', $markup);
        $this->assertStringNotContainsString('<script', $markup);
    }

    public function testTrainingLinkEmitsDeclarativeOverlayCloseAttribute(): void
    {
        $markup = Ajax::trainingLink(42, 'Activity', true);

        $this->assertStringContainsString('data-runalyze-close-overlay', $markup);
        $this->assertStringNotContainsString('onclick', $markup);
    }

    public function testTrainingNavigationAttributesEscapeThePublicUrl(): void
    {
        $this->assertSame('data-runalyze-training-id="42"', Ajax::trainingLinkAttributes(42));
        $this->assertSame(
            'data-runalyze-training-id="42" data-runalyze-training-url="/shared/42?name=&quot;A &amp; B&quot;"',
            Ajax::trainingLinkAttributes(42, '/shared/42?name="A & B"')
        );
    }

    public function testReloadAndOverlayCommandsAreDeclarative(): void
    {
        $flag = new ReflectionProperty(Ajax::class, 'currentReloadFlag');
        $previousFlag = $flag->getValue();
        $previousPlugin = Ajax::$RELOAD_PLUGIN_ID;

        try {
            $flag->setValue(null, Ajax::$RELOAD_NONE);
            $this->assertSame('', Ajax::getReloadCommand());

            Ajax::setReloadFlag(Ajax::$RELOAD_PLUGINS);
            Ajax::$RELOAD_PLUGIN_ID = null;
            $this->assertSame('<template data-runalyze-command="reload-plugins"></template>', Ajax::getReloadCommand());

            Ajax::setPluginIDtoReload(42);
            $this->assertSame('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="42"></template>', Ajax::getReloadCommand());

            Ajax::setReloadFlag(Ajax::$RELOAD_TRAINING);
            $this->assertSame('<template data-runalyze-command="reload-content"></template>', Ajax::getReloadCommand());
            $this->assertSame('<template data-runalyze-command="close-overlay"></template>', Ajax::closeOverlay());
        } finally {
            $flag->setValue(null, $previousFlag);
            Ajax::$RELOAD_PLUGIN_ID = $previousPlugin;
        }
    }

    public function testLegacyReloadFlagValuesMatchSharedFlags(): void
    {
        $this->assertSame(ReloadFlag::NONE, Ajax::$RELOAD_NONE);
        $this->assertSame(ReloadFlag::DATA_BROWSER, Ajax::$RELOAD_DATABROWSER);
        $this->assertSame(ReloadFlag::TRAINING, Ajax::$RELOAD_TRAINING);
        $this->assertSame(ReloadFlag::TRAINING_AND_DATA_BROWSER, Ajax::$RELOAD_DATABROWSER_AND_TRAINING);
        $this->assertSame(ReloadFlag::PLUGINS, Ajax::$RELOAD_PLUGINS);
        $this->assertSame(ReloadFlag::ALL, Ajax::$RELOAD_ALL);
        $this->assertSame(ReloadFlag::PAGE, Ajax::$RELOAD_PAGE);
    }

    #[DataProvider('combinationProvider')]
    public function testCombineReloadFlagsProducesExpectedResult(int $first, int $second, int $expected): void
    {
        $this->assertSame($expected, Ajax::combineReloadFlags($first, $second));
        $this->assertSame($expected, Ajax::combineReloadFlags($second, $first), 'combination must be order-independent');
    }

    /**
     * @return \Iterator<string, array<int, int>>
     */
    public static function combinationProvider(): \Iterator
    {
        yield 'none + databrowser stays databrowser' => [Ajax::$RELOAD_NONE, Ajax::$RELOAD_DATABROWSER, Ajax::$RELOAD_DATABROWSER];
        yield 'databrowser + training merges' => [Ajax::$RELOAD_DATABROWSER, Ajax::$RELOAD_TRAINING, Ajax::$RELOAD_DATABROWSER_AND_TRAINING];
        yield 'databrowser + plugins escalates to all' => [Ajax::$RELOAD_DATABROWSER, Ajax::$RELOAD_PLUGINS, Ajax::$RELOAD_ALL];
        yield 'training + plugins escalates to all' => [Ajax::$RELOAD_TRAINING, Ajax::$RELOAD_PLUGINS, Ajax::$RELOAD_ALL];
        yield 'databrowser and training + plugins escalates to all' => [Ajax::$RELOAD_DATABROWSER_AND_TRAINING, Ajax::$RELOAD_PLUGINS, Ajax::$RELOAD_ALL];
        yield 'databrowser + databrowser and training stays combined' => [Ajax::$RELOAD_DATABROWSER, Ajax::$RELOAD_DATABROWSER_AND_TRAINING, Ajax::$RELOAD_DATABROWSER_AND_TRAINING];
        yield 'all trumps plugins' => [Ajax::$RELOAD_ALL, Ajax::$RELOAD_PLUGINS, Ajax::$RELOAD_ALL];
        yield 'page trumps all' => [Ajax::$RELOAD_PAGE, Ajax::$RELOAD_ALL, Ajax::$RELOAD_PAGE];
        yield 'identical flags are idempotent' => [Ajax::$RELOAD_TRAINING, Ajax::$RELOAD_TRAINING, Ajax::$RELOAD_TRAINING];
    }
}
