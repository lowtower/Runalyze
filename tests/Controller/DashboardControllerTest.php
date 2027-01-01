<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;

#[Group('requiresKernel')]
#[Group('requiresClient')]
final class DashboardControllerTest extends AbstractFixturesAwareWebTestCase
{
    private Account $account;

    private Connection $connection;

    private string $databasePrefix;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = $this->getDefaultAccount();
        $this->connection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->connection->beginTransaction();
        $this->databasePrefix = (string) self::getContainer()->getParameter('database_prefix.unittest');
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();

        parent::tearDown();
    }

    private function addSport(Account $account): int
    {
        $this->connection->insert($this->databasePrefix . 'sport', [
            'accountid' => $account->getId(),
            'name' => 'Running',
            'short' => 0,
            'distances' => 1,
            'internal_sport_id' => InternalSport::Running->value,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function addActivity(Account $account, int $sportId, string $date, string $title): int
    {
        $this->connection->insert($this->databasePrefix . 'training', [
            'accountid' => $account->getId(),
            'sportid' => $sportId,
            'time' => new DateTimeImmutable($date . ' 12:00:00 UTC')->getTimestamp(),
            's' => 3600,
            'title' => $title,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    public function testCalendarShowsTheCurrentMonth(): void
    {
        $this->loginClient($this->Client, $this->account, 'default');

        $page = $this->Client->request('GET', '/calendar');

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(1, preg_match('/start=(\d+)&end=(\d+)/', (string) $page->filter('#refreshDataBrowser')->attr('href'), $range));
        $this->assertSame('01', gmdate('d', (int) $range[1]));
        $this->assertSame('01', gmdate('d', (int) $range[2] + 1));
        $this->assertCount(0, $page->filter('#statistics-nav a[aria-current=page]'));
    }

    public function testCalendarShowsTheRequestedRange(): void
    {
        $id = $this->addActivity($this->account, $this->addSport($this->account), '2020-03-05', 'Spring run');
        $this->loginClient($this->Client, $this->account, 'default');

        $page = $this->Client->request('GET', '/calendar?start=' . strtotime('2020-03-01 UTC') . '&end=' . strtotime('2020-03-31 23:59:59 UTC'));

        $this->assertCount(1, $page->filter('#data-browser #training_' . $id));
    }

    public function testActivitiesAreListedInPagesWithTheNewestFirst(): void
    {
        $sportId = $this->addSport($this->account);
        $ids = array_map(
            fn (int $day): int => $this->addActivity($this->account, $sportId, '2036-01-' . $day, 'Run ' . $day),
            range(1, 21)
        );
        $otherAccount = $this->getEmptyAccount();
        $foreignId = $this->addActivity($otherAccount, $this->addSport($otherAccount), '2036-02-01', 'Foreign run');
        $this->loginClient($this->Client, $this->account, 'default');

        $page = $this->Client->request('GET', '/activities');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(20, $page->filter('#data-browser tr.training'));
        $this->assertSame('training_' . $ids[20], $page->filter('#data-browser tr.training')->first()->attr('id'));
        $this->assertCount(0, $page->filter('#training_' . $foreignId . ', #training_' . $ids[0]));
        $this->assertCount(0, $page->filter('a[href="/activities/list?page=0"]'));

        $list = $this->Client->xmlHttpRequest('GET', (string) $page->filter('a[href="/activities/list?page=2"]')->attr('href'));

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $list->filter('#training_' . $ids[0]));
        $this->assertCount(1, $list->filter('a[href="/activities/list?page=1"]'));
        $this->assertCount(0, $list->filter('#container'));
    }

    public function testActivitiesAreFilteredByTheAddress(): void
    {
        $sportId = $this->addSport($this->account);
        $matchingIds = array_map(
            fn (int $day): int => $this->addActivity($this->account, $sportId, '2023-01-' . $day, 'Long run ' . $day),
            range(1, 21)
        );
        $otherId = $this->addActivity($this->account, $sportId, '2023-02-01', 'Race');
        $this->loginClient($this->Client, $this->account, 'default');

        $form = $this->Client->request('GET', '/activities')->filter('form[action="/activities"]');
        $this->Client->submit($form->form([
            'title' => 'Long run',
            'opt[title]' => 'like',
        ]));
        $page = $this->Client->followRedirect();

        $this->assertSame('title=Long%20run&opt%5Btitle%5D=like', parse_url($page->getUri() ?? '', PHP_URL_QUERY));
        $this->assertCount(0, $page->filter('#training_' . $otherId));
        $this->assertCount(20, $page->filter('#data-browser tr.training'));
        $this->assertCount(1, $page->filter('a[href="/activities"]')->reduce(static fn ($link): bool => str_contains($link->text(), 'Long run')));
        $this->assertSame('title=Long%20run&opt%5Btitle%5D=like', $page->filter('input[name="filters"]')->attr('value'));

        $nextPage = $page->filter('#data-browser nav a')->last()->attr('href');
        $list = $this->Client->xmlHttpRequest('GET', (string) $nextPage);

        $this->assertCount(1, $list->filter('#data-browser-container tr.training'));
        $this->assertCount(1, $list->filter('#training_' . $matchingIds[0]));
    }

    public function testAnalysisShowsTheStatisticsWithoutTheCalendar(): void
    {
        $this->loginClient($this->Client, $this->account, 'default');

        $page = $this->Client->request('GET', '/analysis');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#statistic'));
        $this->assertCount(0, $page->filter('#data-browser'));
    }

    #[TestWith(['/dashboard'])]
    #[TestWith(['/calendar'])]
    #[TestWith(['/activities'])]
    public function testAnActivityCanBeOpenedDirectly(string $path): void
    {
        $id = $this->addActivity($this->account, $this->addSport($this->account), '2023-11-14', 'Own run');
        $otherAccount = $this->getEmptyAccount();
        $foreignId = $this->addActivity($otherAccount, $this->addSport($otherAccount), '2023-11-14', 'Foreign run');
        $this->loginClient($this->Client, $this->account, 'default');

        $page = $this->Client->request('GET', $path . '?id=' . $id);

        $this->assertStringContainsString('Own run', $page->filter('#statistics-inner h1')->text());

        $this->Client->catchExceptions(true);
        $this->Client->request('GET', $path . '?id=' . $foreignId);

        $this->assertStatusCode(404, $this->Client);
    }
}
