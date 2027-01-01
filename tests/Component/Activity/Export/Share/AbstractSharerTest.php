<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\Export\Share;

use App\Component\Activity\AccountActivityViewSettings;
use App\Component\Activity\ActivityDataview;
use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Export\Share\AbstractSharer;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Sport\SportDetails;
use App\Component\Unit\PaceUnit;
use App\Tests\Fake\FakeContext;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class AbstractSharerTestFixture extends AbstractSharer
{
    public function isExternalLink(): bool
    {
        return true;
    }

    public function url(): string
    {
        return 'https://example.com/share';
    }

    public function name(): string
    {
        return 'ExampleService';
    }

    public function iconClass(): string
    {
        return 'fa-example';
    }

    public function isPossible(): bool
    {
        return true;
    }

    public function exposeExternalLink(string $text = ''): string
    {
        return $this->externalLink($text);
    }

    public function exposeText(): string
    {
        return $this->text();
    }
}

#[Group('default')]
final class AbstractSharerTest extends TestCase
{
    private AbstractSharerTestFixture $sharer;

    protected function setUp(): void
    {
        $this->sharer = new AbstractSharerTestFixture(FakeContext::emptyContext(), translator: new FakeTranslator());
    }

    public function testExternalLinkUsesNameWhenNoTextIsGiven(): void
    {
        $html = $this->sharer->exposeExternalLink();

        $this->assertSame(
            '<a href="https://example.com/share" target="_blank" style="display:block!important"><i class="fa fa-example"></i> <strong>ExampleService</strong></a>',
            $html
        );
    }

    public function testExternalLinkUsesGivenTextInsteadOfName(): void
    {
        $html = $this->sharer->exposeExternalLink('Custom Share Text');

        $this->assertStringContainsString('<strong>Custom Share Text</strong>', $html);
        $this->assertStringNotContainsString('ExampleService', $html);
    }

    public function testExternalLinkAlwaysUsesUrlAndIconClassRegardlessOfText(): void
    {
        $html = $this->sharer->exposeExternalLink('Custom Share Text');

        $this->assertStringContainsString('href="https://example.com/share"', $html);
        $this->assertStringContainsString('fa fa-example', $html);
    }

    public function testExternalLinkTreatsStringZeroAsEmptyAndFallsBackToName(): void
    {
        $html = $this->sharer->exposeExternalLink('0');

        $this->assertStringContainsString('<strong>ExampleService</strong>', $html);
        $this->assertStringNotContainsString('<strong>0</strong>', $html);
    }

    public function testShareTextUsesTheSportPaceUnit(): void
    {
        $translator = new FakeTranslator();
        $activity = new ActivityDetails([
            ActivityDetails::DISTANCE => 5.0,
            ActivityDetails::TIME_IN_SECONDS => 1500,
        ], $translator);
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('activity')->willReturn($activity);
        $context->method('titleByTypeOrSport')->willReturn('Running');
        $context->method('dataview')->willReturn(new ActivityDataview($activity, $translator, new AccountActivityViewSettings(new RunalyzeConfigurationList($translator))));
        $context->method('sport')->willReturn(new SportDetails(paceUnit: PaceUnit::SecondsPerMile));

        $this->assertStringContainsString('5,0 km Running in 25:00 (8:03 min/mi)', new AbstractSharerTestFixture($context, translator: $translator)->exposeText());
    }
}
