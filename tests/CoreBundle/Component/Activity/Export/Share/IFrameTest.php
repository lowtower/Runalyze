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
}
