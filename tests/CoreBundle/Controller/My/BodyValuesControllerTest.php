<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller\My;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\User;
use Runalyze\Bundle\CoreBundle\Repository\UserRepository;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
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
        $crawler = $client->request('GET', '/my/body-values/add');

        $this->assertStatusCode(200, $client);

        $this->assertSame('2026-06-15', $crawler->filter('input[name="body_values[time]"]')->attr('value'));

        foreach (['body_general', 'body_analysis', 'body_heartrate', 'body_sleep', 'body_notes'] as $id) {
            $legend = $crawler->filter('#' . $id . ' > legend[data-runalyze-fieldset-toggle=""]');
            $this->assertCount(1, $legend);
            $this->assertNull($legend->attr('onclick'));
            $this->assertCount(1, $legend->filter('button[type="button"][aria-expanded="true"][aria-controls="' . $id . '"]'));
        }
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
        $crawler = $client->request('GET', '/my/body-values/add');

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
        $crawler = $client->request('GET', '/my/body-values/add');
        $token = $crawler->filter('input[name="body_values[_token]"]')
            ->attr('value');

        $existingIds = array_map(
            static fn (User $user): ?int => $user->getId(),
            $this->UserRepository->findAllFor($this->Account)
        );

        $client->request('POST', '/my/body-values/add', [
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

    public function testTableShowsValuesWithUnitsAndPlaceholdersForMissingValues(): void
    {
        $account = $this->registerUniqueAccount();
        foreach ([
            new User()->setTime(1_700_000_000)->setWeight(80.0)->setPulseRest(50)->setPulseMax(190)->setFat(20.0)->setWater(55.0)->setMuscles(40.0),
            new User()->setTime(1_700_100_000),
        ] as $values) {
            $this->UserRepository->save($values->setAccount($account), $account);
        }

        $this->loginClient($this->Client, $account, 'default');
        $page = $this->Client->request('GET', '/my/body-values/table');

        $this->assertStatusCode(200, $this->Client);
        $cells = [];
        foreach (['14.11.2023', '16.11.2023'] as $date) {
            $row = $page->filter('#list-of-all-body-values tbody tr')->reduce(static fn (Crawler $row): bool => str_contains($row->text(), $date));
            $cells[] = $row->filter('td')->slice(3, 7)->each(static fn (Crawler $cell): string => $cell->html());
        }

        $this->assertSame([
            ["80.0\u{A0}<small>kg</small>", '-', "50\u{A0}<small>bpm</small>", "190\u{A0}<small>bpm</small>", "20\u{A0}<small>%</small>", "55\u{A0}<small>%</small>", "40\u{A0}<small>%</small>"],
            ['-', '-', '-', '-', '-', '-', '-'],
        ], $cells);
    }

    public function testEditActionThrowsNotFoundForUnknownId(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/my/body-values/314159/edit');

        $this->assertStatusCode(404, $client);
    }

    public function testEditActionThrowsNotFoundForWrongUser(): void
    {
        $id = $this->insertBodyValuesFor($this->getEmptyAccount());

        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/my/body-values/' . $id . '/edit');

        $this->assertStatusCode(404, $client);
    }

    public function testEditActionRendersFormForCorrectUser(): void
    {
        $id = $this->insertBodyValuesFor($this->Account);

        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/my/body-values/' . $id . '/edit');

        $this->assertStatusCode(200, $client);
    }

    public function testEditActionSavesValidSubmissionAndRedirectsToTable(): void
    {
        $id = $this->insertBodyValuesFor($this->Account);

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/my/body-values/' . $id . '/edit');
        $token = $crawler->filter('input[name="body_values[_token]"]')
            ->attr('value');

        $client->request('POST', '/my/body-values/' . $id . '/edit', [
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
        $page = $client->request('GET', '/my/body-values/table');
        $this->assertStatusCode(200, $client);

        $form = $page->filter('form[action$="/my/body-values/' . $id . '/delete"]');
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
        $client->request('POST', '/my/body-values/' . $id . '/delete');

        $this->isSuccessful($client->getResponse(), false);
        $this->assertInstanceOf(User::class, $this->findFresh(User::class, $id));
    }

    public function testDeleteActionThrowsNotFoundForUnknownId(): void
    {
        $id = $this->insertBodyValuesFor($this->Account);
        $client = $this->makeAuthenticatedClient();
        $token = $this->deleteToken($client, $id);
        $client->request('POST', '/my/body-values/314159/delete', [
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
        $client->request('POST', '/my/body-values/' . $id . '/delete', [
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
        $path = '/my/body-values/' . $id . '/delete';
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
        $this->assertSame('/my/body-values/table', $client->getResponse()->headers->get('Location'));
        $this->assertNull($this->findFresh(User::class, $id));
    }

    public function testTableAction(): void
    {
        $client = $this->makeAuthenticatedClient();
        $page = $client->request('GET', '/my/body-values/table');

        $this->assertStatusCode(200, $client);
        $this->assertCount(1, $page->filter('template[data-runalyze-command="reload-content"]'));
        $this->assertSame(
            ['false', 'false', 'germandate'],
            $page->filter('#list-of-all-body-values th[data-sorter]')->extract(['data-sorter'])
        );
        $this->assertStringNotContainsString('Runalyze.reloadContent();', (string) $client->getResponse()->getContent());

        $fragment = $client->xmlHttpRequest('GET', '/my/body-values/table');

        $this->assertStatusCode(200, $client);
        $this->assertCount(1, $fragment->filter('template[data-runalyze-command="reload-content"]'));
        $this->assertCount(0, $fragment->filter('[data-runalyze-bootstrap]'));
        $this->assertStringNotContainsString('Runalyze.reloadContent();', (string) $client->getResponse()->getContent());
    }
}
