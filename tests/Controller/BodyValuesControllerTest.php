<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Account;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class BodyValuesControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    protected UserRepository $UserRepository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->getDefaultAccount();
        $this->UserRepository = $this->getEntityManager()->getRepository(User::class);
    }

    protected function insertBodyValuesFor(Account $account): int
    {
        $user = new User()
            ->setAccount($account)
            ->setTime(1_700_000_000)
            ->setWeight(80.0);

        $this->UserRepository->save($user, $account);

        return $this->idOf($user);
    }

    public function testAddAction(): void
    {
        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/body-values/add');

        $this->assertStatusCode(200, $client);

        $this->assertSame('2026-06-15', $crawler->filter('input[name="body_values[time]"]')->attr('value'));
    }

    public function testAddActionUsesClockDateInsteadOfLatestEntryDate(): void
    {
        $oldUser = new User()
            ->setAccount($this->Account)
            ->setTime(1_700_000_000)
            ->setPulseRest(50)
            ->setNotes('Previous entry');
        $this->UserRepository->save($oldUser, $this->Account);
        $id = $this->idOf($oldUser);

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/body-values/add');

        $this->assertStatusCode(200, $client);
        $this->assertSame('2026-06-15', $crawler->filter('input[name="body_values[time]"]')->attr('value'));
        $this->assertSame('50', $crawler->filter('input[name="body_values[pulse_rest]"]')->attr('value'));
        $this->assertSame('', $crawler->filter('textarea[name="body_values[notes]"]')->text());

        $previous = $this->findFresh(User::class, $id);
        $this->assertInstanceOf(User::class, $previous);
        $this->assertSame(1_700_000_000, $previous->getTime());
    }

    public function testAddActionSavesValidSubmissionAndLeavesWeightEmptyWhenNotProvided(): void
    {
        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/body-values/add');
        $token = $crawler->filter('input[name="body_values[_token]"]')
            ->attr('value');

        $existingIds = array_map(
            static fn (User $user): ?int => $user->getId(),
            $this->UserRepository->findAllFor($this->Account)
        );

        $client->request('POST', '/body-values/add', [
            'body_values' => [
                '_token' => $token,
                'time' => new \DateTime()->format('Y-m-d'),
                'weight' => '',
                'fat' => '20',
                'water' => '55',
                'muscles' => '40',
                'pulse_rest' => '50',
                'pulse_max' => '180',
                'sleep_duration' => '480',
                'notes' => 'created by testAddActionSavesValidSubmissionAndLeavesWeightEmptyWhenNotProvided',
            ],
        ]);

        $this->assertStatusCode(302, $client);

        $this->getEntityManager()->clear();

        $newUsers = array_values(array_filter(
            $this->UserRepository->findAllFor($this->Account),
            static fn (User $user): bool => ! in_array($user->getId(), $existingIds, true)
        ));

        $this->assertCount(1, $newUsers);
        $this->assertNull($newUsers[0]->getWeight());
        $this->assertEqualsWithDelta(20.0, $newUsers[0]->getFat(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(55.0, $newUsers[0]->getWater(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(40.0, $newUsers[0]->getMuscles(), PHP_FLOAT_EPSILON);
        $this->assertSame(50, $newUsers[0]->getPulseRest());
        $this->assertSame(180, $newUsers[0]->getPulseMax());
        $this->assertSame(480, $newUsers[0]->getSleepDuration());
        $this->assertSame(
            'created by testAddActionSavesValidSubmissionAndLeavesWeightEmptyWhenNotProvided',
            $newUsers[0]->getNotes()
        );
    }

    public function testTableShowsValuesWithUnitsAndLeavesMissingValuesEmpty(): void
    {
        $account = $this->registerUniqueAccount();
        foreach ([
            new User()->setTime(1_700_000_000)->setWeight(80.0)->setPulseRest(50)->setPulseMax(190)->setFat(20.0)->setWater(55.0)->setMuscles(40.0),
            new User()->setTime(1_700_100_000),
        ] as $values) {
            $this->UserRepository->save($values->setAccount($account), $account);
        }

        $this->loginClient($this->Client, $account, 'default');
        $page = $this->Client->request('GET', '/body-values/table');

        $this->assertStatusCode(200, $this->Client);
        $cells = [];
        foreach (['14.11.2023', '16.11.2023'] as $date) {
            $row = $page->filter('#list-of-all-body-values tbody tr')->reduce(static fn (Crawler $row): bool => str_contains($row->text(), $date));
            $cells[] = $row->filter('td')->slice(1, 7)->each(static fn (Crawler $cell): string => $cell->text());
        }

        $this->assertSame([
            ['80.0 kg', '', '50 bpm', '190 bpm', '20 %', '55 %', '40 %'],
            ['', '', '', '', '', '', ''],
        ], $cells);
    }

    public function testTablePaginatesAndSortsOnlyTheCurrentAccountsValues(): void
    {
        $account = $this->registerUniqueAccount();
        $other = $this->getEmptyAccount();
        $this->UserRepository->save(new User()->setAccount($other)->setTime(1_700_000_000)->setWeight(1.0), $other);
        for ($i = 1; $i <= 23; ++$i) {
            $this->UserRepository->save(new User()->setAccount($account)->setTime(1_700_000_000 + $i)->setWeight(100.0 - $i)->setNotes('Entry ' . $i), $account);
        }
        $this->loginClient($this->Client, $account, 'default');

        $page = $this->Client->request('GET', '/body-values/table');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(array_map(static fn (int $i): string => 'Entry ' . $i, range(23, 4)), $page->filter('#list-of-all-body-values tbody tr td:nth-child(9)')->each(static fn (Crawler $cell): string => $cell->text()));

        $page = $this->Client->request('GET', '/body-values/table?sort=weight&ascending=1&size=10&page=2');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(array_map(static fn (int $i): string => 'Entry ' . $i, range(13, 4)), $page->filter('#list-of-all-body-values tbody tr td:nth-child(9)')->each(static fn (Crawler $cell): string => $cell->text()));
        $this->assertSame('ascending', $page->filter('#list-of-all-body-values th:nth-child(2)')->attr('aria-sort'));
        $this->assertSame('weight', $page->filter('select[name="sort"] option[selected]')->attr('value'));
        $this->assertSame('10', $page->filter('select[name="size"] option[selected]')->attr('value'));
        $last = $page->filter('a[aria-label="End"]')->link();
        $page = $this->Client->click($last);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(['Entry 3', 'Entry 2', 'Entry 1'], $page->filter('#list-of-all-body-values tbody tr td:nth-child(9)')->each(static fn (Crawler $cell): string => $cell->text()));

        $page = $this->Client->request('GET', '/body-values/table?sort=weight&ascending=1&size=10&page=999999999');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(3, $page->filter('#list-of-all-body-values tbody tr'));
    }

    public function testTableRejectsInvalidQueryParameters(): void
    {
        $client = $this->makeAuthenticatedClient();
        foreach (['sort=account', 'sort[]=weight', 'ascending=invalid', 'page=0', 'size=0', 'size=11', 'size=51'] as $query) {
            $client->request('GET', '/body-values/table?' . $query);
            $this->assertStatusCode(400, $client);
        }
    }

    public function testEditActionThrowsNotFoundForUnknownId(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/body-values/314159/edit');

        $this->assertStatusCode(404, $client);
    }

    public function testEditActionThrowsNotFoundForWrongUser(): void
    {
        $id = $this->insertBodyValuesFor($this->getEmptyAccount());

        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/body-values/' . $id . '/edit');

        $this->assertStatusCode(404, $client);
    }

    public function testEditActionRendersFormForCorrectUser(): void
    {
        $id = $this->insertBodyValuesFor($this->Account);

        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/body-values/' . $id . '/edit');

        $this->assertStatusCode(200, $client);
    }

    public function testEditActionSavesValidSubmissionAndRedirectsToTable(): void
    {
        $id = $this->insertBodyValuesFor($this->Account);

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/body-values/' . $id . '/edit');
        $token = $crawler->filter('input[name="body_values[_token]"]')
            ->attr('value');

        $client->request('POST', '/body-values/' . $id . '/edit', [
            'body_values' => [
                '_token' => $token,
                'time' => new \DateTime()->format('Y-m-d'),
                'weight' => '82.5',
                'fat' => '18',
                'water' => '58',
                'muscles' => '42',
                'pulse_rest' => '48',
                'pulse_max' => '175',
                'sleep_duration' => '420',
                'notes' => 'updated by testEditActionSavesValidSubmissionAndRedirectsToTable',
            ],
        ]);

        $this->assertStatusCode(302, $client);

        $updated = $this->findFresh(User::class, $id);
        $this->assertInstanceOf(User::class, $updated);

        $this->assertNotNull($updated->getWeight());
        $this->assertEqualsWithDelta(18.0, $updated->getFat(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(58.0, $updated->getWater(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(42.0, $updated->getMuscles(), PHP_FLOAT_EPSILON);
        $this->assertSame(48, $updated->getPulseRest());
        $this->assertSame(175, $updated->getPulseMax());
        $this->assertSame(420, $updated->getSleepDuration());
        $this->assertSame(
            'updated by testEditActionSavesValidSubmissionAndRedirectsToTable',
            $updated->getNotes()
        );
    }

    private function deleteForm(KernelBrowser $client, int $id): Crawler
    {
        $page = $client->request('GET', '/body-values/table');
        $this->assertStatusCode(200, $client);

        $form = $page->filter('form[action$="/body-values/' . $id . '/delete"]');
        $this->assertCount(1, $form);
        $this->assertSame('post', $form->attr('method'));

        return $form;
    }

    private function deleteToken(KernelBrowser $client, int $id): string
    {
        $token = $this->deleteForm($client, $id)->filter('input[name="_token"]')->attr('value');
        $this->assertNotNull($token);

        return $token;
    }

    public function testAnonymousDeleteRequestDoesNotRemoveEntry(): void
    {
        $id = $this->insertBodyValuesFor($this->Account);
        $client = $this->makeClient();
        $client->request('POST', '/body-values/' . $id . '/delete');

        $this->isSuccessful($client->getResponse(), false);
        $this->assertInstanceOf(User::class, $this->findFresh(User::class, $id));
    }

    public function testDeleteActionThrowsNotFoundForUnknownId(): void
    {
        $id = $this->insertBodyValuesFor($this->Account);
        $client = $this->makeAuthenticatedClient();
        $token = $this->deleteToken($client, $id);
        $client->request('POST', '/body-values/314159/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(404, $client);
    }

    public function testDeleteActionThrowsNotFoundForWrongUser(): void
    {
        $ownId = $this->insertBodyValuesFor($this->Account);
        $id = $this->insertBodyValuesFor($this->getEmptyAccount());

        $client = $this->makeAuthenticatedClient();
        $token = $this->deleteToken($client, $ownId);
        $client->request('POST', '/body-values/' . $id . '/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(404, $client);
        $this->assertInstanceOf(User::class, $this->findFresh(User::class, $id));
        $this->assertInstanceOf(User::class, $this->findFresh(User::class, $ownId));
    }

    public function testDeleteActionRejectsSafeMethodsAndMissingInvalidOrQueryTokens(): void
    {
        $id = $this->insertBodyValuesFor($this->Account);
        $client = $this->makeClient();
        $this->loginClient($client, $this->Account, 'default');
        $token = $this->deleteToken($client, $id);
        $path = '/body-values/' . $id . '/delete';
        $query = $path . '?_token=' . rawurlencode($token);

        foreach (['GET', 'HEAD'] as $method) {
            $client->request($method, $query);
            $this->assertStatusCode(405, $client);
            $this->assertInstanceOf(User::class, $this->findFresh(User::class, $id));
        }

        $client = $this->makeClient();
        $this->loginClient($client, $this->Account, 'default');
        $this->deleteForm($client, $id);
        $client->request('POST', $path);
        $this->assertStatusCode(403, $client);
        $this->assertInstanceOf(User::class, $this->findFresh(User::class, $id));

        $client = $this->makeClient();
        $this->loginClient($client, $this->Account, 'default');
        $this->deleteForm($client, $id);
        $client->request('POST', $path, [
            '_token' => 'invalid',
        ]);
        $this->assertStatusCode(403, $client);
        $this->assertInstanceOf(User::class, $this->findFresh(User::class, $id));

        $client = $this->makeClient();
        $this->loginClient($client, $this->Account, 'default');
        $token = $this->deleteToken($client, $id);
        $client->request('POST', $path . '?_token=' . rawurlencode($token));
        $this->assertStatusCode(403, $client);
        $client->jsonRequest('POST', $path, [
            '_token' => $token,
        ]);
        $this->assertStatusCode(403, $client);
        $this->assertInstanceOf(User::class, $this->findFresh(User::class, $id));
    }

    public function testDeleteActionRemovesEntryAndRedirectsForCorrectUser(): void
    {
        $id = $this->insertBodyValuesFor($this->Account);

        $client = $this->makeAuthenticatedClient();
        $client->submit($this->deleteForm($client, $id)->form());

        $this->assertStatusCode(302, $client);
        $this->assertSame('/body-values/table', $client->getResponse()->headers->get('Location'));
        $this->assertNull($this->findFresh(User::class, $id));
    }

    public function testTableAction(): void
    {
        $this->insertBodyValuesFor($this->Account);

        $client = $this->makeAuthenticatedClient();
        $page = $client->request('GET', '/body-values/table');

        $this->assertStatusCode(200, $client);
        $this->assertCount(1, $page->filter('#main #list-of-all-body-values'));
        $this->assertCount(1, $page->filter('#panels'));
        $this->assertCount(0, $page->filter('template[data-runalyze-command="reload-content"]'));
        $this->assertCount(0, $page->filter('[data-runalyze-tablesorter-target], #list-of-all-body-values th[data-sorter]'));
        $this->assertSame('descending', $page->filter('#list-of-all-body-values th[aria-sort]')->attr('aria-sort'));
        $this->assertCount(1, $page->filter('form[method="get"] select[name="sort"]'));
        $this->assertSame('20', $page->filter('select[name="size"] option[selected]')->attr('value'));
        $this->assertStringNotContainsString('Runalyze.reloadContent();', (string) $client->getResponse()->getContent());

        $fragment = $client->xmlHttpRequest('GET', '/body-values/table');

        $this->assertStatusCode(200, $client);
        $this->assertCount(1, $fragment->filter('template[data-runalyze-command="reload-content"]'));
        $this->assertCount(0, $fragment->filter('[data-runalyze-bootstrap]'));
        $this->assertStringNotContainsString('Runalyze.reloadContent();', (string) $client->getResponse()->getContent());
    }
}
