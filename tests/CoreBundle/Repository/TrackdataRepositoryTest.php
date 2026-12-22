<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Repository;

use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Repository\TrackdataRepository;

#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class TrackdataRepositoryTest extends AbstractRepositoryTestCase
{
    private TrackdataRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = $this->getEntityManager()->getRepository(Trackdata::class);
    }

    public function testDoctrineAndContainerResolveTheSameRepository(): void
    {
        $this->assertSame($this->repository, self::getContainer()->get(TrackdataRepository::class));
    }

    public function testFindForActivityRequiresMatchingAccount(): void
    {
        $account = $this->getDefaultAccount();
        $activity = $this->getActivityForDefaultAccount();
        $this->getEntityManager()->getRepository(Training::class)->save($activity);

        $activityId = $this->idOf($activity);
        $this->assertNull($this->repository->findForActivity($activityId, $account));

        $trackdata = new Trackdata()
            ->setActivity($activity)
            ->setAccount($account)
            ->setTime([0, 1, 2]);
        $this->repository->save($trackdata);

        $this->getEntityManager()->clear();

        $stored = $this->repository->findForActivity($activityId, $this->getDefaultAccount());
        $this->assertInstanceOf(Trackdata::class, $stored);
        $this->assertEquals([0, 1, 2], $stored->getTime());
        $this->assertNull($this->repository->findForActivity($activityId, $this->getEmptyAccount()));
    }
}
