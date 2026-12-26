<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset\Column;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\RaceResult;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetMetadataProvider;
use Runalyze\Bundle\CoreBundle\Tests\Component\Activity\RendersTemplatesTrait;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class RaceResultTest extends TestCase
{
    use RendersTemplatesTrait;

    private const array RACE = [
        'id' => 9,
        'race_name' => 'City Run',
        'official_time' => 2400,
        'official_distance' => 10.0,
    ];

    public function testRaceWithoutPlacementsShowsNameDistanceAndTime(): void
    {
        $html = $this->renderCell($this->column()->contentFor($this->context(self::RACE)));

        $this->assertStringStartsWith('<a class="window" href="my/raceresult/9">', $html);
        $this->assertStringContainsString('City Run', $html);
        $this->assertStringContainsString('Official distance: 10', $html);
        $this->assertStringContainsString('Official time: 40:00', $html);
        $this->assertStringNotContainsString('Total', $html);
        $this->assertStringNotContainsString('Age group', $html);
        $this->assertStringNotContainsString('Gender', $html);
    }

    public function testPlacementsAreShownWithParticipants(): void
    {
        $html = $this->renderCell($this->column()->contentFor($this->context([
            ...self::RACE,
            'place_total' => 4,
            'participants_total' => 200,
            'place_ageclass' => 2,
            'participants_ageclass' => 20,
            'place_gender' => 3,
            'participants_gender' => 100,
        ])));

        $this->assertStringContainsString('Total: 4. of 200', $html);
        $this->assertStringContainsString('Age group: 2. of 20', $html);
        $this->assertStringContainsString('Gender: 3. of 100', $html);
    }

    public function testSharedListShowsTheIconWithoutLink(): void
    {
        $this->assertStringStartsWith('<i class="fa fa-fw fa-trophy"', $this->renderCell($this->column()->contentFor($this->context(self::RACE, isShared: true))));
    }

    public function testActivityWithoutRaceResultShowsNothing(): void
    {
        $this->assertSame('', $this->column()->contentFor($this->context([
            'id' => 9,
        ])));
    }

    public function testExampleDoesNotNeedARaceResult(): void
    {
        $html = $this->renderCell($this->column()->exampleFor($this->context([
            'id' => 0,
        ])));

        $this->assertStringContainsString('Race name', $html);
        $this->assertStringContainsString('Total: 4. of 2000', $html);
    }

    private function column(): RaceResult
    {
        return new RaceResult(new FakeTranslator());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function context(array $data, bool $isShared = false): DatasetContext
    {
        return new DatasetContext($data, new FakeTranslator(), $this->createStub(DatasetMetadataProvider::class), isShared: $isShared);
    }
}
