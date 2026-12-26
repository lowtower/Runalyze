<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\Share;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\Html;
use Runalyze\Tests\Fake\FakeContext;
use Runalyze\Tests\Fake\FakeTranslator;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class HtmlTest extends TestCase
{
    public function testThatItsAlwaysPossible(): void
    {
        $this->assertTrue(new Html(FakeContext::onlyWithActivity(
            new ActivityDetails([
                ActivityDetails::IS_PUBLIC => false,
            ], new FakeTranslator())
        ), new FakeTranslator())->isPossible());

        $this->assertTrue(new Html(FakeContext::onlyWithActivity(
            new ActivityDetails([
                ActivityDetails::IS_PUBLIC => true,
            ], new FakeTranslator())
        ), new FakeTranslator())->isPossible());
    }

    public function testMissingValuesAreEmptyAndPrivateActivitiesHaveNoLink(): void
    {
        $data = new Html(FakeContext::emptyContext(), new FakeTranslator())->templateData('https://example.test/shared/1', false);

        $this->assertSame(['', '', ''], [$data['pace'], $data['heart_rate'], $data['elevation']]);
        $this->assertNull($data['url']);
    }

    public function testValuesAndLinkOfAPublicActivity(): void
    {
        $sharer = new Html(FakeContext::onlyWithActivity(new ActivityDetails([
            ActivityDetails::IS_PUBLIC => true,
            ActivityDetails::DISTANCE => 10.0,
            ActivityDetails::TIME_IN_SECONDS => 3000,
            ActivityDetails::HR_AVG => 150,
            ActivityDetails::ELEVATION => 123,
        ], new FakeTranslator())), new FakeTranslator());

        $data = $sharer->templateData('https://example.test/shared/1', false);

        $this->assertStringStartsWith("10,0\u{00A0}km", $data['title']);
        $this->assertSame('50:00', $data['duration']);
        $this->assertStringContainsString("12,0\u{00A0}km/h", $data['pace']);
        $this->assertSame("75\u{00A0}%", $data['heart_rate']);
        $this->assertStringContainsString('123', $data['elevation']);
        $this->assertSame('https://example.test/shared/1', $data['url']);
        $this->assertNull($sharer->templateData('https://example.test/shared/1', true)['url']);
    }
}
