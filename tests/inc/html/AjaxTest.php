<?php

declare(strict_types=1);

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
            $flag->setValue(null, ReloadFlag::NONE);
            $this->assertSame('', Ajax::getReloadCommand());

            Ajax::setReloadFlag(ReloadFlag::PLUGINS);
            Ajax::$RELOAD_PLUGIN_ID = null;
            $this->assertSame('<template data-runalyze-command="reload-plugins"></template>', Ajax::getReloadCommand());

            Ajax::setPluginIDtoReload(42);
            $this->assertSame('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="42"></template>', Ajax::getReloadCommand());

            Ajax::setReloadFlag(ReloadFlag::TRAINING);
            $this->assertSame('<template data-runalyze-command="reload-content"></template>', Ajax::getReloadCommand());
            $this->assertSame('<template data-runalyze-command="close-overlay"></template>', Ajax::closeOverlay());
        } finally {
            $flag->setValue(null, $previousFlag);
            Ajax::$RELOAD_PLUGIN_ID = $previousPlugin;
        }
    }
}
