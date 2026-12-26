<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Activity;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityContextFactory;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class ActivityContextFactoryTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->registerUniqueAccount();
    }

    private function getTrainingRepository(): TrainingRepository
    {
        return $this->getEntityManager()
            ->getRepository(Training::class);
    }

    private function createTrainingForAccount(Account $account): Training
    {
        $activity = new Training()
            ->setAccount($account)
            ->setSport($this->findSportOf($account, InternalSport::Running))
            ->setTime(time())
            ->setS(1800.0);

        $this->getTrainingRepository()
            ->save($activity);

        return $activity;
    }

    private function createFactory(): ActivityContextFactory
    {
        return self::getContainer()->get(ActivityContextFactory::class);
    }

    public function testGetContextWiresTheActivityIntoTheActivityContext(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);

        $context = $this->createFactory()
            ->getContext($activity);

        $this->assertSame($activity, $context->getActivity());
        $this->assertSame($activity->getTime(), $context->getDecorator()->getDateTime()->getTimestamp());
    }

    public function testGetContextLeavesAllOptionalRelatedEntitiesNullForAFreshActivity(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);

        $context = $this->createFactory()
            ->getContext($activity);

        $this->assertNull($context->getTrackdata());
        $this->assertNull($context->getSwimdata());
        $this->assertNull($context->getRoute());
        $this->assertNull($context->getRaceResult());
        $this->assertFalse($context->hasTrackdata());
        $this->assertFalse($context->hasRoute());
        $this->assertFalse($context->hasSwimdata());
        $this->assertFalse($context->hasRaceResult());
    }

    public function testGetContextByIdReturnsTheContextForAnActivityOwnedByTheGivenAccount(): void
    {
        $activity = $this->createTrainingForAccount($this->Account);

        $context = $this->createFactory()
            ->getContextById($this->idOf($activity), $this->idOf($this->Account));

        $this->assertSame($activity->getId(), $context->getActivity()->getId());
    }

    public function testGetContextByIdThrowsForAnUnknownActivityId(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->createFactory()
            ->getContextById(999999999, $this->idOf($this->Account));
    }

    public function testGetContextByIdThrowsWhenTheActivityBelongsToADifferentAccount(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $activity = $this->createTrainingForAccount($otherAccount);

        $this->expectException(InvalidArgumentException::class);

        $this->createFactory()
            ->getContextById($this->idOf($activity), $this->idOf($this->Account));
    }
}
