<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Activity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\HeartRateEnergyModel;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Repository\UserRepository;
use Runalyze\Bundle\CoreBundle\Services\Activity\HeartRateEnergyModelFactory;
use Runalyze\Profile\Athlete\Gender;

#[Group('default')]
final class HeartRateEnergyModelFactoryTest extends TestCase
{
    private const int NOON_ON_2025_06_01 = 1748779200;

    public function testModelUsesWeightAndAgeAtTheTimeOfTheActivity(): void
    {
        $account = $this->account(Gender::FEMALE, 1990);
        $repository = $this->createMock(UserRepository::class);
        $repository->expects($this->once())
            ->method('findWeightAt')
            ->with($account, self::NOON_ON_2025_06_01)
            ->willReturn(65.0);

        $this->assertEquals(
            HeartRateEnergyModel::forAthlete(Gender::FEMALE, 65.0, 35),
            new HeartRateEnergyModelFactory($repository)->createFor($this->activity($account))
        );
    }

    #[DataProvider('incompleteAthletes')]
    public function testNoModelWithoutCompleteAthleteData(int $gender, ?int $birthYear, ?float $weight): void
    {
        $repository = $this->createStub(UserRepository::class);
        $repository->method('findWeightAt')
            ->willReturn($weight);

        $this->assertNull(new HeartRateEnergyModelFactory($repository)->createFor(
            $this->activity($this->account($gender, $birthYear))
        ));
    }

    /**
     * @return iterable<string, array{int, int|null, float|null}>
     */
    public static function incompleteAthletes(): iterable
    {
        yield 'gender' => [Gender::NONE, 1990, 65.0];
        yield 'year of birth' => [Gender::MALE, null, 65.0];
        yield 'plausible year of birth' => [Gender::MALE, 2025, 65.0];
        yield 'weight' => [Gender::MALE, 1990, null];
    }

    private function account(int $gender, ?int $birthYear): Account
    {
        return new Account(1_700_000_000)
            ->setGender($gender)
            ->setBirthyear($birthYear);
    }

    private function activity(Account $account): Training
    {
        return new Training()
            ->setAccount($account)
            ->setTime(self::NOON_ON_2025_06_01);
    }
}
