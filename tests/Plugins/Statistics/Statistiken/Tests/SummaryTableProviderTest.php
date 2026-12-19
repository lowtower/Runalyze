<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Statistiken\Tests;

use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Dataset;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Runalyze\Dataset\Keys;
use Runalyze\Plugins\Statistics\Statistiken\SummaryTableProvider;

#[Group('plugin')]
#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
final class SummaryTableProviderTest extends AbstractFixturesAwareWebTestCase
{
    public function testSharedYearsUseOnlyTheOwnersPublicColumns(): void
    {
        $owner = $this->getDefaultAccount();
        $viewer = $this->getEmptyAccount();
        $manager = $this->getEntityManager();
        $manager->persist(new Dataset()->setAccount($owner)->setKeyId(Keys::DISTANCE)->setStyle('font-weight:bold;')->setPosition(1));
        $manager->persist(new Dataset()->setAccount($owner)->setKeyId(Keys::DURATION)->setStyle('color:red;')->setPrivacy(false));
        $manager->persist(new Dataset()->setAccount($viewer)->setKeyId(Keys::DISTANCE)->setStyle('color:blue;'));
        $manager->persist($this->getActivityForDefaultAccount(strtotime('2023-06-15 UTC'), distance: 7.0));
        $manager->flush();
        $this->loginClient($this->Client, $viewer, 'default');

        $tables = self::getContainer()->get(SummaryTableProvider::class);
        $sportId = $this->getDefaultAccountsRunningSport()->getId();
        $shared = $tables->years($owner, $sportId, public: true);
        $this->assertSame($owner->getUsername(), $shared['publicUsername']);
        $this->assertSame(['font-weight:bold;'], array_column(array_last($shared['rows'])['cells'], 'style'));

        $private = $tables->years($owner, $sportId);
        $this->assertSame(['color:red;', 'font-weight:bold;'], array_column(array_last($private['rows'])['cells'], 'style'));
    }

    public function testFirstYearAveragesStartOnTheFirstActivityDay(): void
    {
        $manager = $this->getEntityManager();
        $manager->persist($this->getActivityForDefaultAccount(strtotime('2023-12-25 12:00 UTC'), distance: 7.0));
        $manager->flush();

        $table = self::getContainer()->get(SummaryTableProvider::class)->years(
            $this->getDefaultAccount(),
            $this->getDefaultAccountsRunningSport()->getId()
        );
        $row = array_last($table['rows']);
        $this->assertSame('2023', $row['label']);
        $this->assertEqualsWithDelta(7.0, $row['averages']['weekly'], 0.001);
        $this->assertEqualsWithDelta(30.4, $row['averages']['monthly'], 0.001);
    }

    public function testYearsRejectAnUnpersistedAccount(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('Summary statistics require a persisted account.');

        self::getContainer()->get(SummaryTableProvider::class)->years(new Account(1_700_000_000), null);
    }

    public function testTableRejectsAnUnpersistedAccount(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('Summary statistics require a persisted account.');

        self::getContainer()->get(SummaryTableProvider::class)->table(
            new Account(1_700_000_000),
            null,
            new DateTimeImmutable('2023-01-01 UTC'),
            new DateTimeImmutable('2024-01-01 UTC'),
            'month',
            '2023',
            false
        );
    }
}
