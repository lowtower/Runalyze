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
use Runalyze\Bundle\CoreBundle\Tests\Component\Activity\RendersTemplatesTrait;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class SplitsTest extends TestCase
{
    use RendersTemplatesTrait;

    public function testSplitsCoveringTheWholeDistanceAreNotShown(): void
    {
        $this->assertSame('', $this->splitsFor(2.0));
    }

    public function testSplitsOfAnActivityWithoutDistanceAreShown(): void
    {
        $this->assertStringContainsString('5:00 / 5:10', $this->splitsFor(null));
    }

    public function testSplitsOfAStoredActivityAreLinkedWithTheAnalysis(): void
    {
        $this->assertStringStartsWith('<a class="window large" data-size="big" href="activity/9/splits-info"><i ', $this->splitsFor(null, 9));
    }

    private function splitsFor(?float $distance, ?int $id = null): string
    {
        $translator = new FakeTranslator();
        $context = new DatasetContext([
            'id' => $id,
            ActivityDetails::DISTANCE => $distance,
            ActivityDetails::SPLITS => '1.00|5:00-1.00|5:10',
        ], $translator, $this->createStub(DatasetMetadataProvider::class), configuration: new RunalyzeConfigurationList($translator));

        return $this->renderCell(new Splits($translator)->contentFor($context));
    }
}
