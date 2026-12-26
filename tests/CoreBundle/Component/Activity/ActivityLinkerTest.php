<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinker;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Tests\Fake\FakeTranslator;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class ActivityLinkerTest extends \PHPUnit\Framework\TestCase
{
    public function testWeekLinkOfLateSundayActivityStaysInTheSameWeek(): void
    {
        $translator = new FakeTranslator();
        $linker = new ActivityLinker(new ActivityDetails([
            'time' => gmmktime(23, 30, 0, 9, 20, 2015),
        ], $translator));
        $start = gmmktime(0, 0, 0, 9, 14, 2015);
        $end = gmmktime(23, 59, 59, 9, 20, 2015);

        $this->assertStringContainsString('href="call/call.DataBrowser.display.php?start=' . $start . '&amp;end=' . $end . '"', $linker->weekLink('Week 38'));
    }

    public function testLinkRendersActivityNavigation(): void
    {
        $linker = new ActivityLinker(new ActivityDetails([
            'id' => 42,
        ], new FakeTranslator()));

        $this->assertSame('<a class="training " href="activity/42" rel="42">Activity</a>', $linker->link('Activity'));
    }

    public function testEditLinkOpensSmallOverlayWithExistingHtmlLabel(): void
    {
        $this->assertSame(
            '<a data-size="small" class="window" href="activity/42/edit"><i></i></a>',
            ActivityLinker::editLink(42, '<i></i>')
        );
    }

    public function testEditLinkEscapesCustomAttributes(): void
    {
        $this->assertSame(
            '<a data-size="small" class="window custom &quot;class&quot;" id="edit &quot;id&quot;" href="activity/42/edit">Edit</a>',
            ActivityLinker::editLink(42, 'Edit', 'edit "id"', 'custom "class"')
        );
    }

    public function testEditUrlBuildsPathFromActivityId(): void
    {
        $Linker = new ActivityLinker(new ActivityDetails([
            'id' => 42,
        ], new FakeTranslator()));

        $this->assertSame('activity/42/edit', $Linker->editUrl());
    }

    public function testUrlToElevationCorrectionBuildsPathFromActivityId(): void
    {
        $Linker = new ActivityLinker(new ActivityDetails([
            'id' => 42,
        ], new FakeTranslator()));

        $this->assertSame('activity/42/elevation-correction', $Linker->urlToElevationCorrection());
    }

    public function testUrlToClimbScoreBuildsPathFromActivityId(): void
    {
        $Linker = new ActivityLinker(new ActivityDetails([
            'id' => 42,
        ], new FakeTranslator()));

        $this->assertSame('activity/42/climb-score', $Linker->urlToClimbScore());
    }

    public function testUrlToElevationInfoBuildsPathFromActivityId(): void
    {
        $Linker = new ActivityLinker(new ActivityDetails([
            'id' => 42,
        ], new FakeTranslator()));

        $this->assertSame('activity/42/elevation-info', $Linker->urlToElevationInfo());
    }

    public function testUrlToUseCalculatedElevationBuildsPathFromActivityId(): void
    {
        $Linker = new ActivityLinker(new ActivityDetails([
            'id' => 42,
        ], new FakeTranslator()));

        $this->assertSame('activity/42/use-calculated-elevation', $Linker->urlToUseCalculatedElevation());
    }

    public function testUrlToVO2maxinfoBuildsPathWithoutQueryStringByDefault(): void
    {
        $Linker = new ActivityLinker(new ActivityDetails([
            'id' => 42,
        ], new FakeTranslator()));

        $this->assertSame('activity/42/vo2max-info', $Linker->urlToVO2maxinfo());
    }

    public function testUrlToVO2maxinfoAppendsQueryStringWhenDataIsGiven(): void
    {
        $Linker = new ActivityLinker(new ActivityDetails([
            'id' => 42,
        ], new FakeTranslator()));

        $this->assertSame('activity/42/vo2max-info?foo=bar', $Linker->urlToVO2maxinfo('foo=bar'));
    }

    public function testUrlToRoundsInfoBuildsPathWithoutQueryStringByDefault(): void
    {
        $Linker = new ActivityLinker(new ActivityDetails([
            'id' => 42,
        ], new FakeTranslator()));

        $this->assertSame('activity/42/splits-info', $Linker->urlToRoundsInfo());
    }

    public function testUrlToRoundsInfoAppendsQueryStringWhenDataIsGiven(): void
    {
        $Linker = new ActivityLinker(new ActivityDetails([
            'id' => 42,
        ], new FakeTranslator()));

        $this->assertSame('activity/42/splits-info?foo=bar', $Linker->urlToRoundsInfo('foo=bar'));
    }

    public function testUnsavedActivityCannotBeLinked(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains('An activity without an id cannot be linked.');

        new ActivityLinker(new ActivityDetails([], new FakeTranslator()))->link('Run');
    }
}
