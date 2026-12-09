<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinkRenderer;

#[Group('default')]
final class ActivityLinkRendererTest extends TestCase
{
    public function testActivityLinkPreservesHtmlLabelAndNavigation(): void
    {
        $this->assertSame(
            '<a class="training " href="activity/42" rel="42"><i></i></a>',
            ActivityLinkRenderer::link(42, '<i></i>')
        );
    }

    public function testTrainingLinkEmitsDeclarativeOverlayCloseAttribute(): void
    {
        $this->assertSame(
            '<a class="training " href="activity/42" rel="42" data-runalyze-close-overlay>Activity</a>',
            ActivityLinkRenderer::link(42, 'Activity', true)
        );
    }

    public function testTrainingNavigationAttributesEscapeThePublicUrl(): void
    {
        $this->assertSame('data-runalyze-training-id="42"', ActivityLinkRenderer::attributes(42));
        $this->assertSame(
            'data-runalyze-training-id="42" data-runalyze-training-url="/shared/42?name=&quot;A &amp; B&quot;"',
            ActivityLinkRenderer::attributes(42, '/shared/42?name="A & B"')
        );
    }
}
