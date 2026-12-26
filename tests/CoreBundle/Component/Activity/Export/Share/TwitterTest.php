<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\Share;

use App\Tests\Fake\FakeContext;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\Twitter;

#[Group('default')]
final class TwitterTest extends TestCase
{
    public function testIconClassReturnsTwitterSpecificCssClasses(): void
    {
        $Twitter = new Twitter(FakeContext::emptyContext(), new FakeTranslator());

        $this->assertSame('fab fa-twitter color-twitter', $Twitter->iconClass());
    }

    public function testNameReturnsTwitter(): void
    {
        $Twitter = new Twitter(FakeContext::emptyContext(), new FakeTranslator());

        $this->assertSame('Twitter', $Twitter->name());
    }

    public function testIsExternalLinkIsTrue(): void
    {
        $Twitter = new Twitter(FakeContext::emptyContext(), new FakeTranslator());

        $this->assertTrue($Twitter->isExternalLink());
    }

    public function testIsPossibleIsUnconditionallyTrue(): void
    {
        $Twitter = new Twitter(FakeContext::emptyContext(), new FakeTranslator());

        $this->assertTrue($Twitter->isPossible());
    }
}
