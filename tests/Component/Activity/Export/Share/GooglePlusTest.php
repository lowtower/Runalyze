<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\Export\Share;

use App\Component\Activity\Export\Share\GooglePlus;
use App\Tests\Fake\FakeContext;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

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
