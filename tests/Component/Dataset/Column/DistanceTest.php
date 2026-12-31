<?php

declare(strict_types=1);

namespace App\Tests\Component\Dataset\Column;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Dataset\Column\Distance;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\DatasetMetadataProvider;
use App\Component\Html\StressColor;
use App\Tests\Component\Activity\RendersTemplatesTrait;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class DistanceTest extends TestCase
{
    use RendersTemplatesTrait;

    #[TestWith([10.0, 20, "+20\u{A0}%"])]
    #[TestWith([16.0, -25, "-25\u{A0}%"])]
    #[TestWith([12.0, 0, ''])]
    #[TestWith([0.0, 0, ''])]
    public function testDistanceIsComparedToThePreviousPeriod(float $previousDistance, int $percentage, string $expected): void
    {
        $translator = new FakeTranslator();
        $context = new DatasetContext([
            ActivityDetails::DISTANCE => 12.0,
            Distance::KEY_DISTANCE_COMPARISON => $previousDistance,
        ], $translator, $this->createStub(DatasetMetadataProvider::class));

        $this->assertStringEndsWith(
            "\u{A0}km <span class=\"text-xs @4xl:inline-block @4xl:w-11\" style=\"color:" . StressColor::forValue(100 * $percentage / 30) . '">' . $expected . '</span>',
            $this->renderCell(new Distance($translator)->contentFor($context))
        );
    }
}
