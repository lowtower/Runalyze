<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Repository;

use Runalyze\Bundle\CoreBundle\Entity\Conf;
use Runalyze\Bundle\CoreBundle\Repository\ConfRepository;

#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class ConfRepositoryTest extends AbstractRepositoryTestCase
{
    protected ConfRepository $ConfRepository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ConfRepository = $this->getEntityManager()
            ->getRepository(Conf::class);
    }

    public function testEmptyDatabase(): void
    {
        $account = $this->getEmptyAccount();

        $this->assertEquals([], $this->ConfRepository->findForAccount($account));
        $this->assertNull($this->ConfRepository->findForAccountAndKey($account, 'SOME_RANDOM_KEY'));
    }

    public function testInsertingAndUpdatingKey(): void
    {
        $account = $this->getEmptyAccount();
        $conf = $this->ConfRepository->updateOrInsert($account, 'cat', 'SOME_KEY', 'foo');

        $this->assertEquals([$conf], $this->ConfRepository->findForAccount($account));
        $this->assertEquals($conf, $this->ConfRepository->findForAccountAndKey($account, 'SOME_KEY'));
        $this->assertSame('foo', $conf->getValue());

        $this->ConfRepository->updateOrInsert($account, 'cat', 'SOME_KEY', 'bar');

        $this->assertCount(1, $this->ConfRepository->findForAccount($account));
        $this->assertSame('bar', $this->ConfRepository->findForAccountAndKey($account, 'SOME_KEY')?->getValue());
    }

    public function testResetDeletesOnlyUnprotectedConfigurationForGivenAccount(): void
    {
        $account = $this->getEmptyAccount();
        $otherAccount = $this->getDefaultAccount();

        $this->ConfRepository->updateOrInsert($account, 'activity-form', 'PLZ', '12345');
        $this->ConfRepository->updateOrInsert($account, 'general', 'DISTANCE_UNIT_SYSTEM', 'imperial');
        $this->ConfRepository->updateOrInsert($account, 'data', 'VO2MAX_FORM', '42');
        $this->ConfRepository->updateOrInsert($otherAccount, 'activity-form', 'PLZ', '56789');

        $this->assertSame(1, $this->ConfRepository->deleteAllForAccountExceptGeneralAndData($account));

        $this->assertNull($this->ConfRepository->findForAccountAndKey($account, 'PLZ'));
        $this->assertSame('imperial', $this->ConfRepository->findForAccountAndKey($account, 'DISTANCE_UNIT_SYSTEM')?->getValue());
        $this->assertSame('42', $this->ConfRepository->findForAccountAndKey($account, 'VO2MAX_FORM')?->getValue());
        $this->assertSame('56789', $this->ConfRepository->findForAccountAndKey($otherAccount, 'PLZ')?->getValue());
    }
}
