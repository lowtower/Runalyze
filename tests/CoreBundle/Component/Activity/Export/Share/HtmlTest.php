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

    public function testThatCodeCanBeCreated(): void
    {
        foreach (FakeContext::examplaryContexts() as $context) {
            $Sharer = new Html($context, new FakeTranslator());

            $output = $Sharer->codeSnippet('https://example.test/shared/1', false);

            $this->assertStringContainsString('class="runalyze-emb"', $output);
            $this->assertStringContainsString('class="runalyze-emb-infos"', $output);
            $this->assertStringContainsString('embedded.js', $output);
        }
    }
}
