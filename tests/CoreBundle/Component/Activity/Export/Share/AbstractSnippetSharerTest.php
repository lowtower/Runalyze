<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\Share;

use App\Tests\Fake\FakeContext;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\Share\AbstractSnippetSharer;

final class AbstractSnippetSharerTestFixture extends AbstractSnippetSharer
{
    public function name(): string
    {
        return 'FixtureSnippet';
    }

    public function isPossible(): bool
    {
        return true;
    }

    public function enum(): int
    {
        return 1;
    }
}

#[Group('default')]
final class AbstractSnippetSharerTest extends TestCase
{
    public function testIconClassReturnsFaCode(): void
    {
        $Sharer = new AbstractSnippetSharerTestFixture(FakeContext::emptyContext(), new FakeTranslator());

        $this->assertSame('fa-code', $Sharer->iconClass());
    }

    public function testIsExternalLinkIsFalse(): void
    {
        $Sharer = new AbstractSnippetSharerTestFixture(FakeContext::emptyContext(), new FakeTranslator());

        $this->assertFalse($Sharer->isExternalLink());
    }
}
