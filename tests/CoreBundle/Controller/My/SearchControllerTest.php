<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller\My;

use Doctrine\DBAL\Connection;
use Runalyze\Bundle\CoreBundle\Component\Account\Registration;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Tag;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class SearchControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->registerUniqueAccount();
    }

    private function registerUniqueAccount(): Account
    {
        $account = new Account()
            ->setUsername('search_test_' . uniqid('', true))
            ->setMail('search_test_' . uniqid('', true) . '@example.test');

        /** @var UserPasswordHasherInterface $passwordEncoder */
        $passwordEncoder = self::getContainer()->get('security.user_password_hasher');

        $registration = new Registration($this->getEntityManager(), $passwordEncoder, new \Runalyze\Tests\Fake\FakeTranslator());
        $registration->setAccount($account);

        $account->setPassword($passwordEncoder->hashPassword($account, 'irrelevant-for-this-test'));
        $registeredAccount = $registration->registerAccount();

        return $this->getEntityManager()
            ->getRepository(Account::class)->find($registeredAccount->getId());
    }

    public function testSearchActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/my/search');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testSearchActionRendersTheSearchFormForAuthenticatedUser(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/my/search');

        $this->assertStatusCode(200, $this->Client);

        $content = (string) $this->Client->getResponse()
            ->getContent();

        $this->assertStringContainsString('Search for activities', $content);
        $this->assertStringContainsString('id="search"', $content);
        $this->assertStringContainsString('id="searchResult"', $content);
        $this->assertStringContainsString('<legend data-runalyze-fieldset-toggle=""><button type="button" aria-expanded="true" aria-controls="search_legend_0">', $content);
        $this->assertStringNotContainsString('Runalyze.toggleFieldset(', $content);
    }

    public function testSearchFormUsesFirstActivityOfAuthenticatedAccount(): void
    {
        $entityManager = $this->getEntityManager();
        $sport = $entityManager->getRepository(Sport::class)->findRunningFor($this->Account, returnNull: true);
        $this->assertInstanceOf(Sport::class, $sport);

        $otherActivity = $this->getActivityForDefaultAccount(gmmktime(12, 0, 0, 6, 15, 2019));
        $firstActivity = $this->getActivityForDefaultAccount(gmmktime(12, 0, 0, 6, 15, 2020))
            ->setAccount($this->Account)
            ->setSport($sport);

        $entityManager->persist($otherActivity);
        $entityManager->persist($firstActivity);
        $entityManager->flush();

        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/my/search');

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('15.06.2020', $crawler->filter('#date-from')->attr('value'));
    }

    public function testSearchActionDisplaysOnlyResultsAfterSubmittingTheForm(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('POST', '/my/search', [
            'resultsPerPage' => 10,
        ]);

        $this->assertStatusCode(200, $this->Client);

        $content = (string) $this->Client->getResponse()
            ->getContent();

        $this->assertStringContainsString('id="searchResult"', $content);
        $this->assertStringNotContainsString('panel-heading', $content);
        $this->assertStringNotContainsString('id="search"', $content);
    }

    public function testLegacySearchLinkPrefillsTheFormAndKeepsQueryPagination(): void
    {
        $db = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $db);
        $accountId = $this->Account->getId();
        $otherAccount = $this->registerUniqueAccount();
        $entityManager = $this->getEntityManager();
        $sportRepository = $entityManager->getRepository(Sport::class);
        $sport = $sportRepository->findRunningFor($this->Account, returnNull: true);
        $otherSport = $sportRepository->findRunningFor($otherAccount, returnNull: true);
        $this->assertInstanceOf(Sport::class, $sport);
        $this->assertInstanceOf(Sport::class, $otherSport);
        $sportId = $sport->getId();
        $otherSportId = $otherSport->getId();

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
            $training = 'INSERT INTO `' . PREFIX . 'training`
                (`accountid`, `sportid`, `time`, `s`, `distance`) VALUES (?, ?, ?, ?, 5)';
            foreach ([1500, 1500, 1800] as $i => $seconds) {
                $db->executeStatement($training, [$accountId, $sportId, gmmktime(12, 0, $i, 6, 1, 2025), $seconds]);
            }

            $db->executeStatement($training, [$otherAccount->getId(), $otherSportId, gmmktime(12, 0, 3, 6, 1, 2025), 1500]);

            $this->loginClient($this->Client, $this->Account, 'default');
            $crawler = $this->Client->request(
                'POST',
                '/my/search?get=true&page=2&time-gt=01.06.2025&time-lt=01.06.2025&val%5Bs%5D=25%3A00',
                [
                    'page' => 1,
                    'resultsPerPage' => 1,
                    'time-gt' => '01.06.2024',
                ]
            );

            $this->assertStatusCode(200, $this->Client);
            $this->assertSame('01.06.2025', $crawler->filter('#date-from')->attr('value'));
            $this->assertSame($sport->getName(), $crawler->filter('#sportid option[value="' . $sportId . '"][selected]')->text());
            $this->assertCount(0, $crawler->filter('#sportid option[value="' . $otherSportId . '"]'));
            $this->assertSame('Account search tag', $crawler->filter('#tagid option[value="' . $tag->getId() . '"]')->text());
            $this->assertCount(0, $crawler->filter('#tagid option[value="' . $otherTag->getId() . '"]'));
            $this->assertSame('25:00', $crawler->filter('#search input[name="s"]')->attr('value'));
            $this->assertStringContainsString('Found 2 activities', $crawler->filter('#searchResult')->text());
            $this->assertCount(1, $crawler->filter('#searchResult a.training[data-runalyze-close-overlay]'));
            $this->assertCount(0, $crawler->filter('#searchResult a.training[onclick]'));
            $this->assertCount(1, $crawler->filter('#search-back'));
            $this->assertSame('1', $crawler->filter('#search-back')->attr('data-runalyze-search-page'));
            $this->assertCount(0, $crawler->filter('#search-next'));
            $this->assertStringNotContainsString('$("#search-back").click(', (string) $this->Client->getResponse()->getContent());
        } finally {
            $db->rollBack();
        }
    }

    public function testSearchActionRedirectsToTheMultiEditorWhenRequested(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('POST', '/my/search', [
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
