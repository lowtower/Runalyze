<?php

declare(strict_types=1);

namespace App\Tests\Component\Dataset\Column;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Dataset\Column\Splits;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\DatasetMetadataProvider;
use App\Tests\Component\Activity\RendersTemplatesTrait;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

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
