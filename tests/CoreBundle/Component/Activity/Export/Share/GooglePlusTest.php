<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\Share;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\GooglePlus;
use Runalyze\Tests\Fake\FakeContext;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class GooglePlusTest extends TestCase
{
    public function testIconClassReturnsGooglePlusSpecificCssClasses(): void
    {
        $GooglePlus = new GooglePlus(FakeContext::emptyContext(), new FakeTranslator());

        $this->assertSame('fab fa-google-plus color-google-plus', $GooglePlus->iconClass());
    }

    public function testNameReturnsGooglePlus(): void
    {
        $GooglePlus = new GooglePlus(FakeContext::emptyContext(), new FakeTranslator());

        $this->assertSame('Google+', $GooglePlus->name());
    }

    public function testIsExternalLinkIsTrue(): void
    {
        $GooglePlus = new GooglePlus(FakeContext::emptyContext(), new FakeTranslator());

        $this->assertTrue($GooglePlus->isExternalLink());
    }
}
