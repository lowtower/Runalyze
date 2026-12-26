<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\Share;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityDataview;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\AbstractSharer;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Tests\Fake\FakeContext;
use Runalyze\Tests\Fake\FakeTranslator;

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

        $this->assertStringContainsString('(8:03/mi)', new AbstractSharerTestFixture($context, translator: $translator)->exposeText());
    }
}
