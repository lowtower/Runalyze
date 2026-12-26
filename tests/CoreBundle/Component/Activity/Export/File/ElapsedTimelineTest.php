<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\File;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\File\ElapsedTimeline;
use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\Pause;

#[Group('default')]
final class ElapsedTimelineTest extends TestCase
{
    /**
     * @param list<int> $times
     * @param list<array{time: int, duration: int}> $pauses
     * @param list<int> $expectedTimes
     * @param array<int, array{int, int}> $expectedPauses
     */
    #[DataProvider('activities')]
    public function testElapsedTimesContainPauses(array $times, array $pauses, array $expectedTimes, array $expectedPauses): void
    {
        $timeline = $this->timeline($times, $pauses);

        $this->assertSame($expectedTimes, array_map($timeline->elapsedTimeAt(...), array_keys($times)));
        $this->assertSame($expectedPauses, array_map(
            static fn (Pause $pause): array => [$pause->getTimeIndex(), (int) $pause->getDuration()],
            $timeline->pauses()
        ));
    }

    /**
     * @return iterable<string, array{list<int>, list<array{time: int, duration: int}>, list<int>, array<int, array{int, int}>}>
     */
    public static function activities(): iterable
    {
        yield 'without pauses' => [[0, 10, 20], [], [0, 10, 20], []];
        yield 'pause between two points' => [[0, 10, 20], [self::pause(12, 60)], [0, 10, 80], [
            2 => [12, 60],
        ]];
        yield 'pause at a point' => [[0, 10, 20], [self::pause(10, 60)], [0, 10, 80], [
            2 => [10, 60],
        ]];
        yield 'points before and after the pause have the same time' => [[0, 10, 10, 20], [self::pause(10, 60)], [0, 10, 70, 80], [
            2 => [10, 60],
        ]];
        yield 'unordered pauses' => [[0, 10, 20], [self::pause(10, 60), self::pause(0, 30)], [0, 40, 110], [
            1 => [0, 30],
            2 => [40, 60],
        ]];
        yield 'two pauses between two points' => [[0, 10, 20], [self::pause(10, 60), self::pause(15, 30)], [0, 10, 110], [
            2 => [10, 90],
        ]];
        yield 'two pauses at the same time' => [[0, 10, 10, 10, 20], [self::pause(10, 60), self::pause(10, 5)], [0, 10, 70, 75, 85], [
            2 => [10, 60],
            3 => [70, 5],
        ]];
        yield 'pause after the last point' => [[0, 10, 20], [self::pause(20, 60)], [0, 10, 20], []];
        yield 'negative pause' => [[0, 10, 20], [self::pause(10, -60)], [0, 10, 20], []];
    }

    public function testPauseBeforeAPoint(): void
    {
        $timeline = $this->timeline([0, 10, 20], [self::pause(10, 60)]);

        $this->assertFalse($timeline->hasPauseBefore(1));
        $this->assertTrue($timeline->hasPauseBefore(2));
        $this->assertSame(10, $timeline->elapsedTimeWithoutPauseBefore(1));
        $this->assertSame(20, $timeline->elapsedTimeWithoutPauseBefore(2));
    }

    public function testTrackdataWithoutTimes(): void
    {
        $timeline = ElapsedTimeline::fromTrackdata(new TrackSeries([]));

        $this->assertSame(0, $timeline->elapsedTimeAt(0));
        $this->assertFalse($timeline->hasPauseBefore(0));
    }

    /**
     * @return array{time: int, duration: int}
     */
    private static function pause(int $time, int $duration): array
    {
        return [
            'time' => $time,
            'duration' => $duration,
        ];
    }

    /**
     * @param list<int> $times
     * @param list<array{time: int, duration: int}> $pauses
     */
    private function timeline(array $times, array $pauses): ElapsedTimeline
    {
        return ElapsedTimeline::fromTrackdata(new TrackSeries([
            TrackSeries::TIME => $times,
            TrackSeries::PAUSES => json_encode($pauses),
        ]));
    }
}
