<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\Anova\QueryGroup;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryGroup\Sport as SportQueryGroup;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Form\Tools\Anova\AnovaData;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class SportQueryGroupTest extends TestCase
{
    public function testAddSelectionToQueryUsesTheSportAliasNotTheMainAlias(): void
    {
        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->expects($this->once())
            ->method('addSelect')
            ->with('sp.id as s')
            ->willReturn($queryBuilder);

        new SportQueryGroup()->addSelectionToQuery($queryBuilder, 'tr', 's', 'sp');
    }

    public function testShowEmptyGroupsReturnsTrue(): void
    {
        $this->assertTrue(new SportQueryGroup()->showEmptyGroups());
    }

    public function testLoadAllGroupsReturnsOnlyTheIntersectionOfAccountSportsAndSelectedSports(): void
    {
        $running = $this->createStub(Sport::class);
        $running->method('getId')
            ->willReturn(1);
        $running->method('getName')
            ->willReturn('Running');

        $cycling = $this->createStub(Sport::class);
        $cycling->method('getId')
            ->willReturn(2);
        $cycling->method('getName')
            ->willReturn('Cycling');

        $swimming = $this->createStub(Sport::class);
        $swimming->method('getId')
            ->willReturn(3);
        $swimming->method('getName')
            ->willReturn('Swimming');

        $selectedRunning = $this->createStub(Sport::class);
        $selectedRunning->method('getId')
            ->willReturn(1);

        $selectedSwimming = $this->createStub(Sport::class);
        $selectedSwimming->method('getId')
            ->willReturn(3);

        $account = $this->createStub(Account::class);

        $sportRepository = $this->createStub(SportRepository::class);
        $sportRepository->method('findAllFor')
            ->willReturnCallback(function (Account $requestedAccount) use ($account, $running, $cycling, $swimming): array {
                $this->assertSame($account, $requestedAccount);
                return [$running, $cycling, $swimming];
            });

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')
            ->willReturnCallback(function (string $className) use ($sportRepository): SportRepository {
                $this->assertSame(Sport::class, $className);
                return $sportRepository;
            });

        $anovaData = $this->createStub(AnovaData::class);
        $anovaData->method('getSport')
            ->willReturn([$selectedRunning, $selectedSwimming]);

        $result = new SportQueryGroup()->loadAllGroups($entityManager, $account, $anovaData);

        $this->assertSame([
            1 => 'Running',
            3 => 'Swimming',
        ], $result);
    }

    public function testLoadAllGroupsReturnsEmptyArrayWhenNoSportsAreSelected(): void
    {
        $sport = $this->createStub(Sport::class);
        $sport->method('getId')
            ->willReturn(1);

        $account = $this->createStub(Account::class);

        $sportRepository = $this->createStub(SportRepository::class);
        $sportRepository->method('findAllFor')
            ->willReturn([$sport]);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')
            ->willReturn($sportRepository);

        $anovaData = $this->createStub(AnovaData::class);
        $anovaData->method('getSport')
            ->willReturn([]);

        $result = new SportQueryGroup()->loadAllGroups($entityManager, $account, $anovaData);

        $this->assertSame([], $result);
    }
}
