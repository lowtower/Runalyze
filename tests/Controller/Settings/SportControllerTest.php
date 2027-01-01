<?php

declare(strict_types=1);

namespace App\Tests\Controller\Settings;

use App\Component\Sport\CalendarView;
use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\Sport;
use App\Entity\Type;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class SportControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->getDefaultAccount();
    }

    /**
     * @throws RuntimeException if the page does not contain exactly one form to edit
     */
    private function getSingleForm(Crawler $crawler): Form
    {
        $forms = $crawler->filter('form:not([action$="/delete"])');

        if ($forms->count() !== 1) {
            throw new RuntimeException(sprintf('Expected exactly one form on the page, found %d.', $forms->count()));
        }

        return $forms->form();
    }

    /**
     * @throws RuntimeException if no form's name attribute contains $partialFormName
     */
    private function getFormByName(Crawler $crawler, string $partialFormName): Form
    {
        $forms = $crawler->filter('form:not([action$="/delete"])');

        for ($i = 0; $i < $forms->count(); $i++) {
            $formNode = $forms->eq($i);
            $name = $formNode->attr('name') ?? '';

            if (str_contains($name, $partialFormName)) {
                return $formNode->form();
            }
        }

        if ($forms->count() === 1) {
            return $forms->eq(0)->form();
        }

        $availableNames = $forms->each(fn ($node) => $node->attr('name') ?? '(no name)');
        throw new RuntimeException(sprintf(
            'No form with name attribute containing "%s" found. Available forms: %s',
            $partialFormName,
            implode(', ', $availableNames)
        ));
    }

    /**
     * @throws RuntimeException if no field name contains $partialName
     */
    private function findFieldName(Form $form, string $partialName): string
    {
        foreach (array_keys($form->all()) as $name) {
            if (str_contains($name, $partialName)) {
                return $name;
            }
        }

        throw new RuntimeException(sprintf(
            'No field containing "%s" found. Available fields: %s',
            $partialName,
            implode(', ', array_keys($form->all()))
        ));
    }

    /**
     * @throws RuntimeException if the scratch sport's edit page renders no deletable type
     */
    private function extractDeleteSportTypeCsrfToken(): string
    {
        $sport = $this->persistSportForAccount($this->Account, 'csrf-token-source-sport');
        $this->persistTypeForSport($sport, $this->Account, 'csrf-token-source-type');

        $crawler = $this->Client->request('GET', '/settings/sport/' . $sport->getId() . '/edit');
        $input = $crawler->filter('#assigned-sport-types form[action$="/delete"] input[name="_token"]')
            ->first();

        if ($input->count() === 0) {
            throw new RuntimeException('Expected the scratch sport to render a deletable activity type to extract a valid CSRF token from.');
        }

        return (string) $input->attr('value');
    }

    /**
     * @throws RuntimeException if the scratch sport's edit page renders no "danger zone" form
     */
    private function extractDeleteSportCsrfToken(): string
    {
        $sport = $this->persistSportForAccount($this->Account, 'csrf-token-source-sport-for-delete');

        $crawler = $this->Client->request('GET', '/settings/sport/' . $sport->getId() . '/edit');
        $input = $crawler->filter('form[action$="/settings/sport/' . $sport->getId() . '/delete"] input[name="_token"]')
            ->first();

        if ($input->count() === 0) {
            throw new RuntimeException('Expected the scratch sport to render a deletable "danger zone" form to extract a valid CSRF token from.');
        }

        return (string) $input->attr('value');
    }

    private function persistSportForAccount(Account $account, string $name = 'Test Sport'): Sport
    {
        $sport = new Sport()
            ->setAccount($account)
            ->setName($name);

        $this->getEntityManager()
            ->persist($sport);
        $this->getEntityManager()
            ->flush();

        $this->getEntityManager()
            ->refresh($sport);

        return $sport;
    }

    private function persistTypeForSport(Sport $sport, Account $account, string $name = 'Test Type'): Type
    {
        $type = new Type()
            ->setAccount($account)
            ->setSport($sport)
            ->setName($name);

        $this->getEntityManager()
            ->persist($type);
        $this->getEntityManager()
            ->flush();

        $this->getEntityManager()
            ->refresh($type);

        return $type;
    }

    public function testOverviewActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/settings/sport');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testOverviewActionIsAccessibleForLoggedInUser(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/settings/sport');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $crawler->filter('#sports'));
        $this->assertGreaterThan(0, $crawler->filter('main#page form[action*="/settings/sport/add/"]:not(.ajax) input[name="_token"]')->count());
        $fragment = $this->Client->xmlHttpRequest('GET', '/settings/sport');
        $this->assertGreaterThan(0, $fragment->filter('button[data-runalyze-post-url*="/settings/sport/add/"][data-target="ajax"]')->count());
    }

    public function testTypeAddActionRequiresAuthentication(): void
    {
        $sport = $this->persistSportForAccount($this->Account);

        $this->Client->request('GET', '/settings/sport/' . $sport->getId() . '/type/add');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testTypeAddActionIsAccessibleForLoggedInUser(): void
    {
        $sport = $this->persistSportForAccount($this->Account);

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/settings/sport/' . $sport->getId() . '/type/add');

        $this->assertStatusCode(200, $this->Client);
    }

    public function testTypeAddActionRejectsMissingAndForeignSports(): void
    {
        $ownSport = $this->persistSportForAccount($this->Account);
        $otherSport = $this->persistSportForAccount($this->getEmptyAccount());
        $this->loginClient($this->Client, $this->Account, 'default');

        $form = $this->getSingleForm($this->Client->request('GET', '/settings/sport/' . $ownSport->getId() . '/type/add'));
        $form[$this->findFieldName($form, '[name]')] = 'Forbidden type';
        $form[$this->findFieldName($form, 'abbr')] = 'FT';

        foreach ([$otherSport->getId(), 999999999] as $sportId) {
            $uri = '/settings/sport/' . $sportId . '/type/add';

            $this->Client->request('GET', $uri);
            $this->assertStatusCode(404, $this->Client);

            $this->Client->request('POST', $uri, $form->getPhpValues());
            $this->assertStatusCode(404, $this->Client);
        }

        $this->getEntityManager()->clear();
        $this->assertSame([], $this->getEntityManager()->getRepository(Type::class)->findBy([
            'sport' => $otherSport->getId(),
        ]));
    }

    public function testSubmittingValidTypeAddFormPersistsNewTypeAndRedirects(): void
    {
        $sport = $this->persistSportForAccount($this->Account);

        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/settings/sport/' . $sport->getId() . '/type/add');
        $form = $this->getSingleForm($crawler);

        $form[$this->findFieldName($form, '[name]')] = 'Long Run';
        $form[$this->findFieldName($form, 'abbr')] = 'LR';

        $this->Client->submit($form);

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/settings/sport/' . $sport->getId() . '/edit', $this->Client->getResponse()->headers->get('Location'));
    }

    public function testTypeEditActionRequiresAuthentication(): void
    {
        $sport = $this->persistSportForAccount($this->Account);
        $type = $this->persistTypeForSport($sport, $this->Account);

        $this->Client->request('GET', '/settings/sport/type/' . $type->getId() . '/edit');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testTypeEditActionReturns404ForUnknownId(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/settings/sport/type/314159/edit');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testTypeEditActionReturns404ForTypeOwnedByAnotherAccount(): void
    {
        $otherSport = $this->persistSportForAccount($this->getEmptyAccount());
        $otherType = $this->persistTypeForSport($otherSport, $this->getEmptyAccount());

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/settings/sport/type/' . $otherType->getId() . '/edit');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testSubmittingValidTypeEditFormPersistsChanges(): void
    {
        $sport = $this->persistSportForAccount($this->Account);
        $type = $this->persistTypeForSport($sport, $this->Account, 'Original Name');

        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/settings/sport/type/' . $type->getId() . '/edit');
        $form = $this->getSingleForm($crawler);

        $form[$this->findFieldName($form, '[name]')] = 'Updated Name';
        $form[$this->findFieldName($form, 'abbr')] = 'UPD';
        $displayMode = $this->findFieldName($form, 'displayMode');
        $this->assertSame(
            ['complete row', 'only icon', 'Inherit from sport'],
            $crawler->filter('select[name="' . $displayMode . '"] option')->extract(['_text'])
        );
        $form[$displayMode] = '1';

        $this->Client->submit($form);
        $this->assertStatusCode(302, $this->Client);

        $reloaded = $this->findFresh(Type::class, $this->idOf($type));
        $this->assertInstanceOf(Type::class, $reloaded);
        $this->assertSame('Updated Name', $reloaded->getName());
        $this->assertSame(CalendarView::OnlyIcon, $reloaded->getDisplayMode());

        $crawler = $this->Client->request('GET', '/settings/sport/' . $sport->getId() . '/edit');
        $this->assertStringContainsString('only icon', $crawler->filter('#assigned-sport-types li:contains("Updated Name")')->text());
    }

    public function testSubmittingTypeFormWithBlankAbbrShowsValidationErrorInsteadOfCrashing(): void
    {
        $sport = $this->persistSportForAccount($this->Account);
        $type = $this->persistTypeForSport($sport, $this->Account, 'Original Name');
        $originalAbbr = $type->getAbbr();

        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/settings/sport/type/' . $type->getId() . '/edit');
        $form = $this->getSingleForm($crawler);

        $form[$this->findFieldName($form, 'abbr')] = '';

        $this->Client->submit($form);

        $this->assertStatusCode(200, $this->Client);

        $reloaded = $this->findFresh(Type::class, $this->idOf($type));
        $this->assertInstanceOf(Type::class, $reloaded);
        $this->assertSame($originalAbbr, $reloaded->getAbbr(), 'A rejected, invalid submission must not have persisted the blank value.');
    }

    public function testDeleteSportTypeActionRequiresAuthentication(): void
    {
        $sport = $this->persistSportForAccount($this->Account);
        $type = $this->persistTypeForSport($sport, $this->Account);

        $this->Client->request('POST', '/settings/sport/type/' . $type->getId() . '/delete');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testDeleteSportTypeActionWithInvalidCsrfTokenDoesNotDelete(): void
    {
        $sport = $this->persistSportForAccount($this->Account);
        $type = $this->persistTypeForSport($sport, $this->Account);

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('POST', '/settings/sport/type/' . $type->getId() . '/delete', [
            '_token' => 'invalid-token',
        ]);

        $this->assertStatusCode(302, $this->Client);
        $this->assertInstanceOf(Type::class, $this->findFresh(Type::class, $this->idOf($type)));
    }

    public function testDeleteSportTypeActionRejectsTypeOwnedByAnotherAccount(): void
    {
        $sport = $this->persistSportForAccount($this->getEmptyAccount());
        $type = $this->persistTypeForSport($sport, $this->getEmptyAccount());

        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->extractDeleteSportTypeCsrfToken();
        $this->Client->request('POST', '/settings/sport/type/' . $type->getId() . '/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(404, $this->Client);
        $this->assertInstanceOf(Type::class, $this->findFresh(Type::class, $this->idOf($type)));
    }

    public function testDeleteSportTypeActionDeletesTypeWithoutTrainings(): void
    {
        $sport = $this->persistSportForAccount($this->Account);
        $type = $this->persistTypeForSport($sport, $this->Account);
        $typeId = $this->idOf($type);

        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->extractDeleteSportTypeCsrfToken();

        $this->Client->request('POST', '/settings/sport/type/' . $typeId . '/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(302, $this->Client);
        $this->assertNull($this->findFresh(Type::class, $typeId));
    }

    public function testDeleteSportTypeActionDoesNotDeleteTypeWithTrainings(): void
    {
        $sport = $this->persistSportForAccount($this->Account);
        $type = $this->persistTypeForSport($sport, $this->Account);

        $training = $this->getActivityForDefaultAccount(time(), 1800, null, $sport);
        $training->setType($type);
        $this->getEntityManager()
            ->persist($training);
        $this->getEntityManager()
            ->flush();

        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->extractDeleteSportTypeCsrfToken();

        $this->Client->request('POST', '/settings/sport/type/' . $type->getId() . '/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(302, $this->Client);
        $this->assertInstanceOf(Type::class, $this->findFresh(Type::class, $this->idOf($type)));
    }

    public function testSportAddActionRequiresAuthentication(): void
    {
        $this->Client->request('GET', '/settings/sport/add/custom');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testSportAddActionCustomRouteRendersForm(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/settings/sport/add/custom');

        $this->assertStatusCode(200, $this->Client);
        $select = $crawler->filter('select[data-runalyze-sport-icon]');
        $this->assertCount(1, $select);
        $this->assertCount(1, $select->filter('option[value="icons8-Running"]'));
        $this->assertCount(1, $select->filter('option[value="icons8-Swimming"]'));
        $this->assertCount(1, $crawler->filter('label[for="' . $select->attr('id') . '"]'));
        $this->assertCount(0, $crawler->filter('.fip-select'));
    }

    public function testSportAddActionWithFreeInternalTypeImmediatelyCreatesSportAndRedirects(): void
    {
        $freeInternalTypes = $this->getEntityManager()
            ->getRepository(Sport::class)->getFreeInternalTypes($this->Account);
        $this->assertNotEmpty($freeInternalTypes, 'Test assumes at least one internal sport type is free for a freshly registered account.');
        $freeInternalTypeId = array_key_first($freeInternalTypes);

        $this->loginClient($this->Client, $this->Account, 'default');
        $form = $this->Client->request('GET', '/settings/sport')
            ->filter('form[action$="/settings/sport/add/' . $freeInternalTypeId . '"]');
        $this->Client->submit($form->form());

        $this->assertStatusCode(302, $this->Client);
        $this->assertStringContainsString('/settings/sport/', (string) $this->Client->getResponse()->headers->get('Location'));

        $sports = $this->getEntityManager()
            ->getRepository(Sport::class)->findBy([
                'account' => $this->Account->getId(),
            ]);
        $matching = array_filter($sports, fn (Sport $s): bool => $s->getInternalSportId() === $freeInternalTypeId);
        $this->assertNotEmpty($matching, sprintf('Expected a new Sport with internalSportId=%d to have been created.', $freeInternalTypeId));
        $this->assertSame($freeInternalTypes[$freeInternalTypeId], array_first($matching)->getName());
    }

    public function testSportAddActionWithAlreadyUsedInternalTypeFallsBackToCustomForm(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->Client->request('GET', '/settings/sport')
            ->filter('form[action*="/settings/sport/add/"] input[name="_token"]')
            ->first()->attr('value');
        $this->Client->request('POST', '/settings/sport/add/' . InternalSport::Cycling->value, [
            '_token' => (string) $token,
        ]);

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/settings/sport/add/custom', $this->Client->getResponse()->headers->get('Location'));
    }

    public function testSportAddActionRejectsUnknownInternalType(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('POST', '/settings/sport/add/99');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testSportAddActionRejectsGetRequestsAndInvalidTokens(): void
    {
        $repository = $this->getEntityManager()->getRepository(Sport::class);
        $freeInternalTypeId = (int) array_key_first($repository->getFreeInternalTypes($this->Account));
        $url = '/settings/sport/add/' . $freeInternalTypeId;
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', $url);
        $this->assertStatusCode(405, $this->Client);
        $this->Client->request('POST', $url);
        $this->assertStatusCode(403, $this->Client);
        $this->Client->request('POST', $url, [
            '_token' => 'invalid',
        ]);
        $this->assertStatusCode(403, $this->Client);

        $this->assertTrue($repository->isInternalTypeFree(InternalSport::from($freeInternalTypeId), $this->Account));
    }

    public function testSubmittingValidCustomSportFormPersistsNewSport(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/settings/sport/add/custom');
        $form = $this->getSingleForm($crawler);

        $form[$this->findFieldName($form, '[name]')] = 'My Custom Sport';
        $form[$this->findFieldName($form, '[img]')] = 'icons8-Swimming';

        $this->Client->submit($form);

        $this->assertStatusCode(302, $this->Client);

        $sports = $this->getEntityManager()
            ->getRepository(Sport::class)->findBy([
                'account' => $this->Account->getId(),
                'name' => 'My Custom Sport',
            ]);
        $this->assertCount(1, $sports);
        $this->assertSame('icons8-Swimming', $sports[0]->getImg());
    }

    public function testSportEditActionRendersInternalChoices(): void
    {
        $sport = $this->persistSportForAccount($this->Account);
        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/settings/sport/' . $sport->getId() . '/edit');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $crawler->filter('select[name$="[internalSportId]"]'));
        $this->assertGreaterThan(1, $crawler->filter('select[name$="[internalSportId]"] option')->count());
    }

    public function testSportEditActionRequiresAuthentication(): void
    {
        $sport = $this->persistSportForAccount($this->Account);

        $this->Client->request('GET', '/settings/sport/' . $sport->getId() . '/edit');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testSportEditActionReturns404ForUnknownId(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/settings/sport/314159/edit');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testSportEditActionReturns404ForSportOwnedByAnotherAccount(): void
    {
        $otherSport = $this->persistSportForAccount($this->getEmptyAccount());

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/settings/sport/' . $otherSport->getId() . '/edit');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testSubmittingValidSportEditFormPersistsChanges(): void
    {
        $sport = $this->persistSportForAccount($this->Account, 'Original Sport Name');

        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/settings/sport/' . $sport->getId() . '/edit');
        $form = $this->getFormByName($crawler, 'sport');

        $form[$this->findFieldName($form, '[name]')] = 'Updated Sport Name';
        $form[$this->findFieldName($form, '[img]')] = 'icons8-Running';
        $form[$this->findFieldName($form, '[short]')] = '1';
        $form[$this->findFieldName($form, '[isMain]')] = '1';
        $this->assertSame('January', $crawler->filter('#sport_seasonStart option[selected]')->text());
        $form[$this->findFieldName($form, '[seasonStart]')] = '11';

        $this->Client->submit($form);

        $this->assertStatusCode(302, $this->Client);

        $reloaded = $this->findFresh(Sport::class, $this->idOf($sport));
        $this->assertInstanceOf(Sport::class, $reloaded);
        $this->assertSame('Updated Sport Name', $reloaded->getName());
        $this->assertSame('icons8-Running', $reloaded->getImg());
        $this->assertTrue($reloaded->getShort());
        $this->assertTrue($reloaded->isMain());
        $this->assertSame(11, $reloaded->getSeasonStart());

        $crawler = $this->Client->request('GET', '/settings/sport');
        $this->assertStringContainsString('only icon', $crawler->filter('#sports li:contains("Updated Sport Name")')->text());
    }

    public function testBothThresholdsAreSaved(): void
    {
        $sport = $this->persistSportForAccount($this->Account, 'Running');

        $this->submitThresholds($sport, '142', '163');

        $this->assertStatusCode(302, $this->Client);
        $reloaded = $this->findFresh(Sport::class, $this->idOf($sport));
        $this->assertSame([142, 163], [$reloaded?->getFirstThreshold(), $reloaded?->getSecondThreshold()]);
    }

    public function testThresholdsAreEstimatedUntilTheyAreEntered(): void
    {
        $sport = $this->getEntityManager()->getRepository(Sport::class)->findOneBy([
            'account' => $this->Account,
            'internalSportId' => InternalSport::Running->value,
        ]);
        $this->assertInstanceOf(Sport::class, $sport);
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->assertStringContainsString('164 and 186 bpm', $this->Client->request('GET', '/settings/sport/' . $sport->getId() . '/edit')->filter('#SportForm')->text());

        $sport->setFirstThreshold(142)->setSecondThreshold(163);
        $this->getEntityManager()->flush();

        $this->assertStringNotContainsString('Rule of thumb', $this->Client->request('GET', '/settings/sport/' . $sport->getId() . '/edit')->filter('#SportForm')->text());
    }

    #[TestWith(['142', '', 'Both thresholds are needed.'])]
    #[TestWith(['', '163', 'Both thresholds are needed.'])]
    #[TestWith(['163', '163', 'The second threshold has to be higher than the first one.'])]
    #[TestWith(['142', '300', 'This value should be between 40 and 250.'])]
    public function testRejectsInvalidThresholds(string $first, string $second, string $message): void
    {
        $sport = $this->persistSportForAccount($this->Account, 'Running');

        $crawler = $this->submitThresholds($sport, $first, $second);

        $this->assertStringContainsString($message, $crawler->filter('form[name="sport"]')->text());
        $this->assertNull($this->findFresh(Sport::class, $this->idOf($sport))?->getSecondThreshold());
    }

    private function submitThresholds(Sport $sport, string $first, string $second): Crawler
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $form = $this->getFormByName($this->Client->request('GET', '/settings/sport/' . $sport->getId() . '/edit'), 'sport');
        $form[$this->findFieldName($form, '[firstThreshold]')] = $first;
        $form[$this->findFieldName($form, '[secondThreshold]')] = $second;

        return $this->Client->submit($form);
    }

    public function testPaceZonesAreSavedInSecondsPerKilometerAndShownInTheUnitOfTheSport(): void
    {
        $sport = $this->persistSportForAccount($this->Account, 'Sport with zones');

        $this->submitPaceZones($sport, [[
            'name' => '',
            'pace' => '10',
        ], [
            'name' => 'Tempo',
            'pace' => '14,4',
        ]]);

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame(
            [250.0, 360.0],
            array_column($this->findFresh(Sport::class, $this->idOf($sport))?->getPaceZones() ?? [], 'pace')
        );

        $zones = $this->Client->followRedirect()
            ->filter('#paceZones .bounds input');
        $this->assertSame(['Tempo', '14.4', null, '10'], $zones->each(static fn (Crawler $input): ?string => $input->attr('value')));

        $this->submitPaceZones($sport, []);

        $this->assertStatusCode(302, $this->Client);
        $this->assertNull($this->findFresh(Sport::class, $this->idOf($sport))?->getPaceZones());
    }

    /**
     * @param list<array{name: string, pace: string}> $zones
     */
    #[DataProvider('invalidPaceZones')]
    public function testInvalidPaceZonesAreNotSaved(array $zones, string $message): void
    {
        $sport = $this->persistSportForAccount($this->Account, 'Sport with zones');

        $this->submitPaceZones($sport, $zones);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString($message, $this->Client->getCrawler()->filter('#SportForm')->text());
        $this->assertNull($this->findFresh(Sport::class, $this->idOf($sport))?->getPaceZones());
    }

    /**
     * @return iterable<string, array{list<array{name: string, pace: string}>, string}>
     */
    public static function invalidPaceZones(): iterable
    {
        yield 'pace for a sport with speed' => [[[
            'name' => 'Tempo',
            'pace' => '4:30',
        ]], 'Please enter a speed such as 12.5.'];
        yield 'several paces for a sport with speed' => [[[
            'name' => 'Easy',
            'pace' => '6:00',
        ], [
            'name' => 'Tempo',
            'pace' => '4:30',
        ]], 'Please enter a speed such as 12.5.'];
        yield 'several missing paces' => [[[
            'name' => 'Easy',
            'pace' => '',
        ], [
            'name' => 'Tempo',
            'pace' => '',
        ]], 'This value should not be blank.'];
        yield 'missing pace' => [[[
            'name' => 'Tempo',
            'pace' => '',
        ]], 'This value should not be blank.'];
        yield 'long name' => [[[
            'name' => str_repeat('a', 26),
            'pace' => '10',
        ]], 'This value is too long.'];
        yield 'same pace twice' => [[[
            'name' => 'Tempo',
            'pace' => '10',
        ], [
            'name' => 'Interval',
            'pace' => '10.0',
        ]], 'Each pace zone needs a different pace.'];
    }

    /**
     * @param list<string> $bounds
     */
    #[DataProvider('invalidHeartRateZones')]
    public function testInvalidHeartRateZonesAreNotSaved(array $bounds): void
    {
        $sport = $this->persistSportForAccount($this->Account, 'Sport with zones');
        $this->loginClient($this->Client, $this->Account, 'default');
        $form = $this->getFormByName($this->Client->request('GET', '/settings/sport/' . $sport->getId() . '/edit'), 'sport');
        $values = $form->getPhpValues();
        $values['sport']['hrZoneBounds'] = $bounds;

        $this->Client->request('POST', $form->getUri(), $values);

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame([], $this->findFresh(Sport::class, $this->idOf($sport))?->getHrZoneBounds() ?? []);
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function invalidHeartRateZones(): iterable
    {
        yield 'several bounds without a number' => [['Easy', 'Tempo']];
        yield 'several empty bounds' => [['', '']];
    }

    /**
     * @param list<array{name: string, pace: string}> $zones
     */
    private function submitPaceZones(Sport $sport, array $zones): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $form = $this->getFormByName($this->Client->request('GET', '/settings/sport/' . $sport->getId() . '/edit'), 'sport');

        $values = $form->getPhpValues();
        $values['sport']['paceZones'] = $zones;

        $this->Client->request('POST', $form->getUri(), $values);
    }

    public function testSubmittingSportFormWithBlankNameShowsValidationErrorInsteadOfCrashing(): void
    {
        $sport = $this->persistSportForAccount($this->Account, 'Original Sport Name');

        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->request('GET', '/settings/sport/' . $sport->getId() . '/edit');
        $form = $this->getFormByName($crawler, 'sport');

        $form[$this->findFieldName($form, '[name]')] = '';

        $this->Client->submit($form);

        $this->assertStatusCode(200, $this->Client);

        $reloaded = $this->findFresh(Sport::class, $this->idOf($sport));
        $this->assertSame('Original Sport Name', $reloaded?->getName(), 'A rejected, invalid submission must not have persisted the blank value.');
    }

    public function testSportDeleteActionRequiresAuthentication(): void
    {
        $sport = $this->persistSportForAccount($this->Account);

        $this->Client->request('POST', '/settings/sport/' . $sport->getId() . '/delete');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testSportDeleteActionWithInvalidCsrfTokenDoesNotDelete(): void
    {
        $sport = $this->persistSportForAccount($this->Account);

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('POST', '/settings/sport/' . $sport->getId() . '/delete', [
            '_token' => 'invalid-token',
        ]);

        $this->assertStatusCode(302, $this->Client);
        $this->assertInstanceOf(Sport::class, $this->findFresh(Sport::class, $this->idOf($sport)));
    }

    public function testSportDeleteActionRejectsSportOwnedByAnotherAccount(): void
    {
        $sport = $this->persistSportForAccount($this->getEmptyAccount());

        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->extractDeleteSportCsrfToken();
        $this->Client->request('POST', '/settings/sport/' . $sport->getId() . '/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(404, $this->Client);
        $this->assertInstanceOf(Sport::class, $this->findFresh(Sport::class, $this->idOf($sport)));
    }

    public function testSportDeleteActionDeletesSportWithoutTrainings(): void
    {
        $sport = $this->persistSportForAccount($this->Account);
        $sportId = $this->idOf($sport);

        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->extractDeleteSportCsrfToken();

        $this->Client->request('POST', '/settings/sport/' . $sportId . '/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(302, $this->Client);
        $this->assertNull($this->findFresh(Sport::class, $sportId));
    }

    public function testSportDeleteActionDoesNotDeleteSportWithTrainings(): void
    {
        $sport = $this->persistSportForAccount($this->Account);

        $training = $this->getActivityForDefaultAccount(time(), 1800, null, $sport);
        $this->getEntityManager()
            ->persist($training);
        $this->getEntityManager()
            ->flush();

        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->extractDeleteSportCsrfToken();

        $this->Client->request('POST', '/settings/sport/' . $sport->getId() . '/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(302, $this->Client);
        $this->assertInstanceOf(Sport::class, $this->findFresh(Sport::class, $this->idOf($sport)));
    }
}
