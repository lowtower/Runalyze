<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class AjaxTest extends TestCase
{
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
}
