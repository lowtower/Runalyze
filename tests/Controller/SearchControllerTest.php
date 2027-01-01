<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Component\Account\TimezoneIds;
use App\Component\Date\LocalTime;
use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\Sport;
use App\Entity\Tag;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class SearchControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    private string $databasePrefix;

    protected function setUp(): void
    {
        parent::setUp();

        $this->databasePrefix = (string) self::getContainer()->getParameter('database_prefix.unittest');

        $this->Account = $this->registerUniqueAccount();
    }

    public function testSearchActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/search');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testSearchActionRendersTheSearchFormForAuthenticatedUser(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $crawler = $this->Client->request('GET', '/search');

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('2027-01-01', $crawler->filter('#date-from')->attr('value'));
        $this->assertSame('2027-01-01', $crawler->filter('#date-to')->attr('value'));

        $content = (string) $this->Client->getResponse()
            ->getContent();

        $this->assertStringContainsString('Search for activities', $content);
        $this->assertStringContainsString('id="search"', $content);
        $this->assertCount(1, $crawler->filter('#main form#search:not(.ajax)'));
        $this->assertCount(1, $crawler->filter('#panels'));
        $this->assertStringContainsString('id="searchResult"', $content);
        $this->assertCount(5, $crawler->filter('#search fieldset.collapsed button[aria-expanded="false"]'));
        $this->assertStringNotContainsString('Runalyze.toggleFieldset(', $content);
    }

    public function testSearchRouteUsesTheCanonicalForm(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $page = $this->Client->request('GET', '/search');
        $this->assertCount(1, $page->filter('#main form#search[action$="/search#searchResult"]'));
        $fragment = $this->Client->xmlHttpRequest('GET', '/search');
        $this->assertCount(1, $fragment->filter('form#search:not(.ajax)[action$="/search#searchResult"]'));
        $this->assertCount(0, $fragment->filter('#panels'));
    }

    public function testSearchFormUsesFirstActivityOfAuthenticatedAccount(): void
    {
        $entityManager = $this->getEntityManager();
        $sport = $entityManager->getRepository(Sport::class)->findRunningFor($this->Account, returnNull: true);
        $this->assertInstanceOf(Sport::class, $sport);

        $otherActivity = $this->getActivityForDefaultAccount(new DateTimeImmutable('2019-06-15 12:00 UTC')->getTimestamp());
        $firstActivity = $this->getActivityForDefaultAccount(new DateTimeImmutable('2020-06-15 12:00 UTC')->getTimestamp())
            ->setAccount($this->Account)
            ->setSport($sport);

        $entityManager->persist($otherActivity);
        $entityManager->persist($firstActivity);
        $entityManager->flush();

        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/search');

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('2020-06-15', $crawler->filter('#date-from')->attr('value'));
        $this->assertSame('2027-01-01', $crawler->filter('#date-to')->attr('value'));
    }

    public function testSearchFormStartsWithTheLocalDateOfAnActivityInTheEvening(): void
    {
        $this->Account->setTimezone(TimezoneIds::idOf('Europe/Berlin'));
        $firstActivity = $this->getActivityForDefaultAccount(
            LocalTime::fromString('2020-06-15 23:30')->getTimestamp(),
            sport: $this->findSportOf($this->Account, InternalSport::Running)
        );
        $this->getEntityManager()->persist($firstActivity->setAccount($this->Account));
        $this->getEntityManager()->flush();

        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/search');

        $this->assertSame('2020-06-15', $crawler->filter('#date-from')->attr('value'));
    }

    public function testSearchActionKeepsTheFormWithResultsForAFragmentRequest(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->xmlHttpRequest('POST', '/search', [
            'resultsPerPage' => 10,
        ]);

        $this->assertStatusCode(200, $this->Client);

        $content = (string) $this->Client->getResponse()
            ->getContent();

        $this->assertStringContainsString('id="searchResult"', $content);
        $this->assertStringNotContainsString('panel-heading', $content);
        $this->assertStringContainsString('id="search"', $content);
    }

    #[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
    public function testLegacySearchLinkPrefillsTheFormAndKeepsQueryPagination(): void
    {
        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $db);
        $accountId = $this->idOf($this->Account);
        $otherAccount = $this->registerUniqueAccount();
        $entityManager = $this->getEntityManager();
        $sportRepository = $entityManager->getRepository(Sport::class);
        $sport = $sportRepository->findRunningFor($this->Account, returnNull: true);
        $otherSport = $sportRepository->findRunningFor($otherAccount, returnNull: true);
        $this->assertInstanceOf(Sport::class, $sport);
        $this->assertInstanceOf(Sport::class, $otherSport);
        $sportId = $this->idOf($sport);
        $otherSportId = $this->idOf($otherSport);

        $managedAccount = $entityManager->getReference(Account::class, $accountId);
        $managedOtherAccount = $entityManager->getReference(Account::class, $otherAccount->getId());
        $this->assertInstanceOf(Account::class, $managedAccount);
        $this->assertInstanceOf(Account::class, $managedOtherAccount);

        $tag = new Tag()->setAccount($managedAccount)->setTag('Account search tag');
        $otherTag = new Tag()->setAccount($managedOtherAccount)->setTag('Other account search tag');
        $entityManager->persist($tag);
        $entityManager->persist($otherTag);
        $entityManager->flush();

        $db->beginTransaction();
        try {
            $training = 'INSERT INTO `' . $this->databasePrefix . 'training`
                (`accountid`, `sportid`, `time`, `s`, `distance`) VALUES (?, ?, ?, ?, 5)';
            foreach ([1500, 1500, 1800] as $i => $seconds) {
                $db->executeStatement($training, [$accountId, $sportId, new DateTimeImmutable('2025-06-01 12:00:0' . $i . ' UTC')->getTimestamp(), $seconds]);
            }

            $db->executeStatement($training, [$otherAccount->getId(), $otherSportId, new DateTimeImmutable('2025-06-01 12:00:03 UTC')->getTimestamp(), 1500]);

            $this->loginClient($this->Client, $this->Account, 'default');
            $crawler = $this->Client->request(
                'POST',
                '/search?get=true&page=2&time-gt=01.06.2025&time-lt=01.06.2025&val%5Bs%5D=25%3A00',
                [
                    'page' => 1,
                    'resultsPerPage' => 1,
                    'time-gt' => '01.06.2024',
                ]
            );

            $this->assertStatusCode(200, $this->Client);
            $this->assertSame('2025-06-01', $crawler->filter('#date-from')->attr('value'));
            $this->assertSame('2025-06-01', $crawler->filter('#date-to')->attr('value'));
            $this->assertSame($sport->getName(), $crawler->filter('#sportid option[value="' . $sportId . '"][selected]')->text());
            $this->assertCount(0, $crawler->filter('#sportid option[value="' . $otherSportId . '"]'));
            $this->assertSame('Account search tag', $crawler->filter('#tagid option[value="' . $tag->getId() . '"]')->text());
            $this->assertCount(0, $crawler->filter('#tagid option[value="' . $otherTag->getId() . '"]'));
            $this->assertSame('25:00', $crawler->filter('#search input[name="s"]')->attr('value'));
            $this->assertCount(1, $crawler->filter('#search-activity:not(.collapsed) input[name="s"]'));
            $this->assertStringContainsString('Found 2 activities', $crawler->filter('#searchResult')->text());
            $this->assertCount(1, $crawler->filter('#searchResult tr[data-activity-result] > th > a[href^="activity/"]:not(.training)'));
            $this->assertCount(0, $crawler->filter('#searchResult a.training[onclick]'));
            $this->assertCount(1, $crawler->filter('#search-back'));
            $this->assertSame('1', $crawler->filter('button#search-back[form="search"]')->attr('value'));
            $this->assertCount(0, $crawler->filter('#search-next'));
            $this->assertStringNotContainsString('$("#search-back").click(', (string) $this->Client->getResponse()->getContent());
        } finally {
            $db->rollBack();
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
    public function testSearchFindsOnlyActivitiesOfTheAccount(): void
    {
        $this->Client->catchExceptions(false);
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->request('GET', '/search');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#search'));

        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');

        $db->beginTransaction();
        try {
            $title = 'Search ' . uniqid('', true);
            $statement = 'INSERT INTO `' . $this->databasePrefix . 'training` (`accountid`, `sportid`, `time`, `s`, `distance`, `title`) VALUES (?, ?, ?, 1500, 5, ?)';
            $time = new DateTimeImmutable('2025-06-01 12:00 UTC')->getTimestamp();
            $db->executeStatement($statement, [$this->Account->getId(), 765432, $time, $title]);
            $db->executeStatement($statement, [0, 765432, $time, $title]);

            $page = $this->Client->request('POST', '/search', [
                'title' => $title,
                'date-from' => '01.06.2025',
                'date-to' => '01.06.2025',
            ]);
            $this->assertStatusCode(200, $this->Client);
            $this->assertStringContainsString('Found 1 activities', $page->filter('#searchResult')->text());
            $this->assertCount(1, $page->filter('#searchResult tr[data-activity-result] > th > a[href^="activity/"]:not(.training)'));
            $this->assertCount(1, $page->filter('#main #search'));
        } finally {
            $db->rollBack();
        }
    }

    public function testSearchActionRedirectsToTheMultiEditorWhenRequested(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('POST', '/search', [
            'send-to-multi-editor' => '1',
        ]);

        $response = $this->Client->getResponse();

        $this->assertTrue($response->isRedirect());
        $this->assertStringContainsString(
            '/activity/multi-editor',
            (string) $response->headers->get('Location')
        );
    }
}
