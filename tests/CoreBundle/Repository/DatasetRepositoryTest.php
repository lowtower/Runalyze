<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Repository;

use Runalyze\Bundle\CoreBundle\Entity\Dataset;
use Runalyze\Bundle\CoreBundle\Repository\DatasetRepository;

#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class DatasetRepositoryTest extends AbstractRepositoryTestCase
{
    private DatasetRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = $this->getEntityManager()->getRepository(Dataset::class);
    }

    public function testDoctrineAndContainerResolveTheSameRepository(): void
    {
        $this->assertSame($this->repository, self::getContainer()->get(DatasetRepository::class));
    }

    public function testFindAllForOrdersByPositionAndRestrictsResultsToAccount(): void
    {
        $account = $this->getEmptyAccount();
        $otherAccount = $this->getDefaultAccount();
        $this->assertSame([], $this->repository->findAllFor($account));

        $later = new Dataset()->setAccount($account)->setKeyId(1)->setPosition(2);
        $earlier = new Dataset()->setAccount($account)->setKeyId(2)->setPosition(1);
        $this->repository->save($later);
        $this->repository->save($earlier);

        $this->assertSame([$earlier, $later], $this->repository->findAllFor($account));
        $this->assertNotContains($earlier, $this->repository->findAllFor($otherAccount));
        $this->assertNotContains($later, $this->repository->findAllFor($otherAccount));

        $this->repository->remove($earlier);

        $this->assertSame([$later], $this->repository->findAllFor($account));
    }
}
