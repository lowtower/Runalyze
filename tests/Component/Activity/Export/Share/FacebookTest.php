<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\Export\Share;

use App\Component\Activity\Export\Share\Facebook;
use App\Tests\Fake\FakeContext;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class FacebookTest extends TestCase
{
    public function testIconClassReturnsFacebookSpecificCssClasses(): void
    {
        $Facebook = new Facebook(FakeContext::emptyContext(), new FakeTranslator());

        $this->assertSame('fab fa-facebook color-facebook', $Facebook->iconClass());
    }

    public function testNameReturnsFacebook(): void
    {
        $Facebook = new Facebook(FakeContext::emptyContext(), new FakeTranslator());

        $this->assertSame('Facebook', $Facebook->name());
    }

    public function testIsExternalLinkIsTrue(): void
    {
        $Facebook = new Facebook(FakeContext::emptyContext(), new FakeTranslator());

        $this->assertTrue($Facebook->isExternalLink());
    }
}
