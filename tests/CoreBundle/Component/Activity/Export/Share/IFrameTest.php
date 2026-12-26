<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\Share;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\IFrame;
use Runalyze\Tests\Fake\FakeContext;
use Runalyze\Tests\Fake\FakeTranslator;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class IFrameTest extends TestCase
{
    public function testFeasibility(): void
    {
        $this->assertFalse(new IFrame(FakeContext::onlyWithActivity(
            new ActivityDetails([
                ActivityDetails::IS_PUBLIC => false,
            ], new FakeTranslator())
        ), new FakeTranslator())->isPossible());

        $this->assertTrue(new IFrame(FakeContext::onlyWithActivity(
            new ActivityDetails([
                ActivityDetails::IS_PUBLIC => true,
            ], new FakeTranslator())
        ), new FakeTranslator())->isPossible());
    }

    public function testThatCodeCanBeCreated(): void
    {
        $context = FakeContext::emptyContext();
        $Sharer = new IFrame($context, new FakeTranslator());
        $output = $Sharer->codeSnippet('https://example.test/shared/1', 320, 480);

        $this->assertStringContainsString('<iframe', $output);
        $this->assertStringContainsString('src="https://example.test/shared/1?mode=iframe&amp;utm_medium=referral&amp;utm_source=iframe"', $output);
        $this->assertStringContainsString('width="320" height="480"', $output);
        $this->assertFalse($context->activity()->isPublic());
    }
}
