<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset\Column;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\Splits;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetMetadataProvider;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class SplitsTest extends TestCase
{
    public function testSplitsCoveringTheWholeDistanceAreNotShown(): void
    {
        $this->assertSame('', $this->splitsFor(2.0));
    }

    public function testSplitsOfAnActivityWithoutDistanceAreShown(): void
    {
        $this->assertStringContainsString('5:00 / 5:10', $this->splitsFor(null));
    }

    private function splitsFor(?float $distance): string
    {
        $translator = new FakeTranslator();
        $context = new DatasetContext([
            ActivityDetails::DISTANCE => $distance,
            ActivityDetails::SPLITS => '1.00|5:00-1.00|5:10',
        ], $translator, $this->createStub(DatasetMetadataProvider::class), configuration: new RunalyzeConfigurationList($translator));

        return new Splits($translator)->stringFor($context);
    }
}
