<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\Export\Share;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Export\Share\IFrame;
use App\Tests\Fake\FakeContext;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\TestCase;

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
