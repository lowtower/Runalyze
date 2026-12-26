<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset\Column;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\Distance;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetMetadataProvider;
use Runalyze\Bundle\CoreBundle\Component\Html\StressColor;
use Runalyze\Bundle\CoreBundle\Tests\Component\Activity\RendersTemplatesTrait;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class DistanceTest extends TestCase
{
    use RendersTemplatesTrait;

    #[TestWith([10.0, 20, "+20\u{A0}%"])]
    #[TestWith([16.0, -25, "-25\u{A0}%"])]
    #[TestWith([12.0, 0, '-'])]
    #[TestWith([0.0, 0, '-'])]
    public function testDistanceIsComparedToThePreviousPeriod(float $previousDistance, int $percentage, string $expected): void
    {
        $translator = new FakeTranslator();
        $context = new DatasetContext([
            ActivityDetails::DISTANCE => 12.0,
            Distance::KEY_DISTANCE_COMPARISON => $previousDistance,
        ], $translator, $this->createStub(DatasetMetadataProvider::class));

        $this->assertStringEndsWith(
            "\u{A0}km <small style=\"display:inline-block;width:55px;color:" . StressColor::forValue(100 * $percentage / 30) . '">' . $expected . '</small>',
            $this->renderCell(new Distance($translator)->contentFor($context))
        );
    }
}
