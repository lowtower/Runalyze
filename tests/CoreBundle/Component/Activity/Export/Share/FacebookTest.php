<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\Share;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\Facebook;
use Runalyze\Tests\Fake\FakeContext;
use Runalyze\Tests\Fake\FakeTranslator;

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
