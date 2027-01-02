<?php

declare(strict_types=1);

namespace App\Tests\Services\Activity;

use App\Component\Account\Gender;
use App\Component\Account\TimezoneIds;
use App\Component\Running\RunningAgeGradeLookup;
use App\Entity\Account;
use App\Services\Activity\AgeGradeLookup;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\AgeGrade\AgeGrade;
use Runalyze\AgeGrade\Table\FemaleTable;
use Runalyze\AgeGrade\Table\FemaleTrackTable;
use Runalyze\AgeGrade\Table\MaleTable;
use Runalyze\AgeGrade\Table\MaleTrackTable;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

#[Group('default')]
final class AgeGradeLookupTest extends TestCase
{
    #[DataProvider('timezones')]
    public function testCurrentYearDependsOnTheTimezoneOfTheAccount(string $timezone, int $expectedAge): void
    {
        $account = new Account(1_700_000_000)
            ->setGender(Gender::Female)
            ->setBirthyear(1990)
            ->setTimezone(TimezoneIds::idOf($timezone));

        $this->assertEquals(new RunningAgeGradeLookup(new FemaleTable(), new FemaleTrackTable(), $expectedAge), $this->ageGradeLookup()->getLookup($account));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function timezones(): iterable
    {
        yield 'already next year' => ['Europe/Berlin', 36];
        yield 'still current year' => ['America/New_York', 35];
    }

    public function testNoLookupWithoutBirthyearOrAccount(): void
    {
        $this->assertNull($this->ageGradeLookup()->getLookup(new Account(1_700_000_000)->setGender(Gender::Male)));
        $this->assertNull($this->ageGradeLookup()->getLookup());
    }

    public function testDefaultLookup(): void
    {
        $this->assertEquals(new RunningAgeGradeLookup(new MaleTable(), new MaleTrackTable(), 25), $this->ageGradeLookup()->getDefaultLookup());
    }

    public function testRoadAndTrackReferencesAreSelectedIndependently(): void
    {
        $lookup = $this->ageGradeLookup()->getDefaultLookup();
        $this->assertSame(227.0, $lookup->getAgeStandard(1.61));
        $this->assertSame(1584.0, $lookup->getAgeStandard(10.0));
        $this->assertSame(7235.0, $lookup->getAgeStandard(42.2));
        $this->assertSame(52800.0, $lookup->getAgeStandard(200.0));
        $this->assertSame(205.8, $lookup->getAgeStandard(1.5));
        $this->assertSame(440.67, $lookup->getAgeStandard(3.0, true));
        $this->assertNotSame($lookup->getAgeStandard(3.0), $lookup->getAgeStandard(3.0, true));
        $this->assertSame(1584.0, $lookup->getAgeStandard(10.0, true));
        $this->assertSame('Alan Jones / USATF (2025)', $lookup->getSourceLabel(10.0));
        $this->assertSame('Runalyze v2.2.0 / WMA', $lookup->getSourceLabel(1.5));
        $this->assertSame('Runalyze v2.2.0 / WMA', $lookup->getSourceLabel(3.0, true));
    }

    public function testShortRaceGradesRetainSubsecondPrecision(): void
    {
        $lookup = $this->ageGradeLookup()->getDefaultLookup();
        $grade = $lookup->getAgeGrade(0.1, 12.75, isTrack: true);
        $this->assertInstanceOf(AgeGrade::class, $grade);
        $this->assertEqualsWithDelta(9.58 / 12.75, $grade->getPerformance(), 1e-12);
    }

    public function testMissingOrOutOfRangeResultsHaveNoAgeGrade(): void
    {
        $lookup = $this->ageGradeLookup()->getDefaultLookup();
        foreach ([0.0, 0.05, 200.01, INF, NAN] as $distance) {
            $this->assertNull($lookup->getAgeStandard($distance));
            $this->assertNull($lookup->getAgeGrade($distance, 2400.0));
            $this->assertNull($lookup->getSourceLabel($distance));
        }
        $this->assertNull($lookup->getAgeGrade(null, 2400.0));
        $this->assertNull($lookup->getSourceLabel(null));
        $this->assertNull($lookup->getAgeGrade(10.0, 0.0));
        $this->assertNull($lookup->getAgeGrade(10.0, INF));
    }

    public function testNonPositiveAgeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RunningAgeGradeLookup(new MaleTable(), new MaleTrackTable(), 0);
    }

    private function ageGradeLookup(): AgeGradeLookup
    {
        return new AgeGradeLookup(new TokenStorage(), new MockClock('2025-12-31 23:30:00 UTC'));
    }
}
