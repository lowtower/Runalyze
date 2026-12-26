<?php

declare(strict_types=1);

namespace App\Tests\Services\Activity;

use App\Component\Account\Gender;
use App\Component\Account\TimezoneIds;
use App\Entity\Account;
use App\Services\Activity\AgeGradeLookup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\AgeGrade\Lookup;
use Runalyze\AgeGrade\Table\FemaleTable;
use Runalyze\AgeGrade\Table\MaleTable;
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

        $this->assertEquals(new Lookup(new FemaleTable(), $expectedAge), $this->ageGradeLookup()->getLookup($account));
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
        $this->assertEquals(new Lookup(new MaleTable(), 25), $this->ageGradeLookup()->getDefaultLookup());
    }

    private function ageGradeLookup(): AgeGradeLookup
    {
        return new AgeGradeLookup(new TokenStorage(), new MockClock('2025-12-31 23:30:00 UTC'));
    }
}
