<?php

declare(strict_types=1);

namespace Runalyze\View\Activity;

use ReflectionProperty;
use Runalyze\Configuration;
use Runalyze\Model\Activity;
use Runalyze\Parameter\Application\WeekStart;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\TranslatorRegistry;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class LinkerTest extends \PHPUnit\Framework\TestCase
{
    public function testWeekLinkUsesExplicitTranslatorWithoutRegistry(): void
    {
        $translator = new FakeTranslator();
        $weekStart = Configuration::General($translator)->weekStart();
        $originalWeekStart = $weekStart->value();
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
            $weekStart->set(WeekStart::MONDAY);
            $linker = new Linker(new Activity\Entity([
                'time' => mktime(12, 0, 0, 9, 17, 2015),
            ], $translator), $translator);
            $start = gmmktime(0, 0, 0, 9, 14, 2015);
            $end = gmmktime(23, 59, 50, 9, 20, 2015);

            $this->assertStringContainsString('href="call/call.DataBrowser.display.php?start=' . $start . '&amp;end=' . $end . '"', $linker->weekLink('Week 38'));
            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $weekStart->set($originalWeekStart);
            $property->setValue(null, $originalTranslator);
        }
    }

    public function testLinkRendersActivityNavigation(): void
    {
        $linker = new Linker(new Activity\Entity([
            'id' => 42,
        ]));

        $this->assertSame('<a class="training " href="activity/42" rel="42">Activity</a>', $linker->link('Activity'));
    }

    public function testEditLinkOpensSmallOverlayWithExistingHtmlLabel(): void
    {
        $this->assertSame(
            '<a data-size="small" class="window" href="activity/42/edit"><i></i></a>',
            Linker::editLink(42, '<i></i>')
        );
    }

    public function testEditLinkEscapesCustomAttributes(): void
    {
        $this->assertSame(
            '<a data-size="small" class="window custom &quot;class&quot;" id="edit &quot;id&quot;" href="activity/42/edit">Edit</a>',
            Linker::editLink(42, 'Edit', 'edit "id"', 'custom "class"')
        );
    }

    public function testEditUrlBuildsPathFromActivityId(): void
    {
        $Linker = new Linker(new Activity\Entity([
            'id' => 42,
        ]), new \Runalyze\Tests\Fake\FakeTranslator());

        $this->assertSame('activity/42/edit', $Linker->editUrl());
    }

    public function testUrlToElevationCorrectionBuildsPathFromActivityId(): void
    {
        $Linker = new Linker(new Activity\Entity([
            'id' => 42,
        ]), new \Runalyze\Tests\Fake\FakeTranslator());

        $this->assertSame('activity/42/elevation-correction', $Linker->urlToElevationCorrection());
    }

    public function testUrlToClimbScoreBuildsPathFromActivityId(): void
    {
        $Linker = new Linker(new Activity\Entity([
            'id' => 42,
        ]), new \Runalyze\Tests\Fake\FakeTranslator());

        $this->assertSame('activity/42/climb-score', $Linker->urlToClimbScore());
    }

    public function testUrlToElevationInfoBuildsPathWithoutQueryStringByDefault(): void
    {
        $Linker = new Linker(new Activity\Entity([
            'id' => 42,
        ]), new \Runalyze\Tests\Fake\FakeTranslator());

        $this->assertSame('activity/42/elevation-info', $Linker->urlToElevationInfo());
    }

    public function testUrlToElevationInfoAppendsQueryStringWhenDataIsGiven(): void
    {
        $Linker = new Linker(new Activity\Entity([
            'id' => 42,
        ]), new \Runalyze\Tests\Fake\FakeTranslator());

        $this->assertSame('activity/42/elevation-info?foo=bar', $Linker->urlToElevationInfo('foo=bar'));
    }

    public function testUrlToVO2maxinfoBuildsPathWithoutQueryStringByDefault(): void
    {
        $Linker = new Linker(new Activity\Entity([
            'id' => 42,
        ]), new \Runalyze\Tests\Fake\FakeTranslator());

        $this->assertSame('activity/42/vo2max-info', $Linker->urlToVO2maxinfo());
    }

    public function testUrlToVO2maxinfoAppendsQueryStringWhenDataIsGiven(): void
    {
        $Linker = new Linker(new Activity\Entity([
            'id' => 42,
        ]), new \Runalyze\Tests\Fake\FakeTranslator());

        $this->assertSame('activity/42/vo2max-info?foo=bar', $Linker->urlToVO2maxinfo('foo=bar'));
    }

    public function testUrlToRoundsInfoBuildsPathWithoutQueryStringByDefault(): void
    {
        $Linker = new Linker(new Activity\Entity([
            'id' => 42,
        ]), new \Runalyze\Tests\Fake\FakeTranslator());

        $this->assertSame('activity/42/splits-info', $Linker->urlToRoundsInfo());
    }

    public function testUrlToRoundsInfoAppendsQueryStringWhenDataIsGiven(): void
    {
        $Linker = new Linker(new Activity\Entity([
            'id' => 42,
        ]), new \Runalyze\Tests\Fake\FakeTranslator());

        $this->assertSame('activity/42/splits-info?foo=bar', $Linker->urlToRoundsInfo('foo=bar'));
    }
}
