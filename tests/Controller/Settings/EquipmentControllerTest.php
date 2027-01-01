<?php

declare(strict_types=1);

namespace App\Tests\Controller\Settings;

use App\Entity\Account;
use App\Entity\Equipment;
use App\Entity\EquipmentType;
use App\Repository\EquipmentRepository;
use App\Repository\EquipmentTypeRepository;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use DateTimeImmutable;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class EquipmentControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    protected EquipmentTypeRepository $EquipmentTypeRepository;

    protected EquipmentRepository $EquipmentRepository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->getDefaultAccount();
        $this->EquipmentTypeRepository = $this->getEntityManager()->getRepository(EquipmentType::class);
        $this->EquipmentRepository = $this->getEntityManager()->getRepository(Equipment::class);
    }

    /**
     * @return array{0: KernelBrowser, 1: string}
     *
     * @throws RuntimeException if the equipment overview renders no deletable category
     */
    protected function createAuthenticatedClientWithDeleteEquipmentCategoryCsrfToken(): array
    {
        $this->insertEquipmentTypeFor($this->Account);

        $client = $this->makeAuthenticatedClient();

        $crawler = $client->request('GET', '/settings/equipment');
        $input = $crawler->filter('form[action*="/equipment/category/"] input[name="_token"]')
            ->first();

        if ($input->count() === 0) {
            throw new RuntimeException('Expected the equipment overview to render at least one deletable category to extract a valid CSRF token from.');
        }

        return [$client, (string) $input->attr('value')];
    }

    /**
     * @return array{0: KernelBrowser, 1: string}
     *
     * @throws RuntimeException if the scratch equipment's edit page renders no "danger zone" form
     */
    protected function createAuthenticatedClientWithDeleteEquipmentCsrfToken(): array
    {
        $equipmentType = $this->insertEquipmentTypeFor($this->Account);
        $equipment = $this->insertEquipmentFor($this->Account, $equipmentType);

        $client = $this->makeAuthenticatedClient();

        $crawler = $client->request('GET', '/settings/equipment/' . $equipment->getId() . '/edit');
        $input = $crawler->filter('form[action$="/delete"] input[name="_token"]')
            ->first();

        if ($input->count() === 0) {
            throw new RuntimeException('Expected the scratch equipment edit page to render a deletable "danger zone" form to extract a valid CSRF token from.');
        }

        return [$client, (string) $input->attr('value')];
    }

    protected function insertEquipmentTypeFor(Account $account): EquipmentType
    {
        $equipmentType = new EquipmentType()->setAccount($account);

        $this->EquipmentTypeRepository->save($equipmentType);

        return $equipmentType;
    }

    protected function insertEquipmentFor(Account $account, EquipmentType $equipmentType): Equipment
    {
        $equipment = new Equipment()
            ->setName('Test Equipment')
            ->setAccount($account)
            ->setType($equipmentType);

        $this->EquipmentRepository->save($equipment);

        return $equipment;
    }

    public function testOverviewAction(): void
    {
        $client = $this->makeAuthenticatedClient();
        $page = $client->request('GET', '/settings/equipment');

        $this->assertStatusCode(200, $client);
        $this->assertCount(1, $page->filter('main#page [data-runalyze-dashboard-url="/dashboard"]'));
        $this->assertCount(1, $page->filter('main#page a[href$="/settings/equipment/category/add"]:not(.window)'));

        $fragment = $client->xmlHttpRequest('GET', '/settings/equipment');
        $this->assertStatusCode(200, $client);
        $this->assertCount(1, $fragment->filter('a:not(.window):not([data-size])[href$="/settings/equipment/category/add"]'));
        $this->assertCount(0, $fragment->filter('[data-runalyze-dashboard-url]'));
    }

    public function testCategoryAction(): void
    {
        $client = $this->makeAuthenticatedClient();
        $page = $client->request('GET', '/settings/equipment/category/add');

        $this->assertStatusCode(200, $client);
        $this->assertCount(1, $page->filter('main#page form[name="equipment_category"]:not(.ajax)'));
        $this->assertCount(1, $page->filter('main#page a[href$="/settings/equipment"]:not(.window)'));
    }

    public function testCategoryTableActionRedirectsToOverviewForUnknownType(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/settings/equipment/category/314159/table');

        $this->assertStatusCode(302, $client);
        $this->assertSame(
            '/settings/equipment',
            $client->getResponse()
                ->headers->get('Location')
        );
    }

    public function testCategoryTableRedirectsToOverviewForAnotherAccountsCategory(): void
    {
        $category = $this->insertEquipmentTypeFor($this->getEmptyAccount());
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/settings/equipment/category/' . $category->getId() . '/table');

        $this->assertStatusCode(302, $client);
        $this->assertSame('/settings/equipment', $client->getResponse()->headers->get('Location'));
    }

    public function testCategoryTableCountsOnlyActivitiesOfTheEquipmentOwner(): void
    {
        $category = $this->insertEquipmentTypeFor($this->Account);
        $equipment = $this->insertEquipmentFor($this->Account, $category);
        $this->getEntityManager()->persist($this->getActivityForDefaultAccount(null, 1800, 5.0)->addEquipment($equipment));
        $this->getEntityManager()->persist($this->getActivityForDefaultAccount(null, 2400, 10.0)
            ->setAccount($this->getEmptyAccount())
            ->addEquipment($equipment));
        $this->getEntityManager()->flush();

        $client = $this->makeAuthenticatedClient();
        $page = $client->request('GET', '/settings/equipment/category/' . $category->getId() . '/table');

        $this->assertStatusCode(200, $client);
        $row = $page->filter('main#page #list-of-all-equipment tbody tr');
        $this->assertCount(1, $row->filter('a[href$="/edit"]:not(.window)'));
        $this->assertCount(1, $row);
        $this->assertSame('Test Equipment', $row->filter('td')->first()->text());
        $this->assertSame('1x', $row->filter('td')->eq(1)->text());
        $this->assertCount(0, $page->filter('#list-of-all-equipment th[data-sorter]'));
        $this->assertSame('default', $page->filter('select[name="sort"] option[selected]')->attr('value'));
    }

    public function testCategoryTableSortsUsedEquipmentAndPreservesTheSelectedOrder(): void
    {
        $category = $this->insertEquipmentTypeFor($this->Account);
        $first = $this->insertEquipmentFor($this->Account, $category)->setName('Zebra')->setDistance(100.0);
        $second = $this->insertEquipmentFor($this->Account, $category)->setName('Alpha')->setDistance(9.0);
        $this->getEntityManager()->persist($this->getActivityForDefaultAccount(null, 1800, 100.0)->addEquipment($first));
        $this->getEntityManager()->persist($this->getActivityForDefaultAccount(null, 2400, 9.0)->addEquipment($second));
        $this->getEntityManager()->flush();

        $client = $this->makeAuthenticatedClient();
        $url = '/settings/equipment/category/' . $category->getId() . '/table';
        $page = $client->request('GET', $url . '?sort=name&ascending=1');
        $this->assertStatusCode(200, $client);
        $this->assertSame(['Alpha', 'Zebra'], $page->filter('#list-of-all-equipment tbody tr td:first-child')->each(
            static fn (Crawler $cell): string => $cell->text()
        ));
        $this->assertSame('name', $page->filter('select[name="sort"] option[selected]')->attr('value'));
        $this->assertSame('1', $page->filter('select[name="ascending"] option[selected]')->attr('value'));
        $this->assertSame('ascending', $page->filter('#list-of-all-equipment th[aria-sort]')->attr('aria-sort'));
        $this->assertCount(0, $page->filter('#list-of-all-equipment[data-runalyze-tablesorter]'));

        $page = $client->request('GET', $url . '?sort=averageDistance&ascending=0');
        $this->assertStatusCode(200, $client);
        $this->assertSame(['Zebra', 'Alpha'], $page->filter('#list-of-all-equipment tbody tr td:first-child')->each(
            static fn (Crawler $cell): string => $cell->text()
        ));
        $this->assertSame('descending', $page->filter('#list-of-all-equipment th[aria-sort]')->attr('aria-sort'));
    }

    public function testCategoryTableRejectsInvalidSortParameters(): void
    {
        $category = $this->insertEquipmentTypeFor($this->Account);
        $client = $this->makeAuthenticatedClient();
        $url = '/settings/equipment/category/' . $category->getId() . '/table';

        foreach (['sort=unknown', 'ascending=invalid', 'sort[]=name'] as $query) {
            $client->request('GET', $url . '?' . $query);
            $this->assertStatusCode(400, $client);
        }
    }

    public function testCategoryTableActionRendersHintWithoutUsedEquipment(): void
    {
        $equipmentType = $this->insertEquipmentTypeFor($this->Account);
        $equipmentType->addSport($this->getDefaultAccountsRunningSport());

        $this->EquipmentTypeRepository->save($equipmentType);

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/settings/equipment/category/' . $equipmentType->getId() . '/table');

        $this->assertStatusCode(200, $client);
        $this->assertStringContainsString('There are no equipment objects for this category.', $crawler->text());
    }

    public function testTypeAddActionSavesValidSubmissionAndRedirectsToEdit(): void
    {
        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/settings/equipment/category/add');
        $token = $crawler->filter('input[name="equipment_category[_token]"]')
            ->attr('value');

        $existingIds = array_map(
            static fn (EquipmentType $type): ?int => $type->getId(),
            $this->EquipmentTypeRepository->findAllFor($this->Account)
        );

        $client->request('POST', '/settings/equipment/category/add', [
            'equipment_category' => [
                '_token' => $token,
                'name' => 'Running Shoes',
                'input' => (string) EquipmentType::CHOICE_SINGLE,
                'maxKm' => '',
                'maxTime' => '30:00',
                'sport' => [$this->getDefaultAccountsRunningSport()->getId()],
            ],
        ]);

        $this->assertStatusCode(302, $client);

        $this->getEntityManager()->clear();

        $newTypes = array_values(array_filter(
            $this->EquipmentTypeRepository->findAllFor($this->Account),
            static fn (EquipmentType $type): bool => ! in_array($type->getId(), $existingIds, true)
        ));

        $this->assertCount(1, $newTypes);
        $this->assertSame(
            '/settings/equipment/category/' . $newTypes[0]->getId() . '/edit',
            $client->getResponse()
                ->headers->get('Location')
        );
        $this->assertSame('Running Shoes', $newTypes[0]->getName());
        $this->assertSame(EquipmentType::CHOICE_SINGLE, $newTypes[0]->getInput());
        $this->assertSame(1800, $newTypes[0]->getMaxTime());
        $this->assertCount(1, $newTypes[0]->getSport());
    }

    public function testTypeEditActionThrowsNotFoundForUnknownId(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/settings/equipment/category/314159/edit');

        $this->assertStatusCode(404, $client);
    }

    public function testTypeEditActionThrowsNotFoundForWrongAccount(): void
    {
        $equipmentType = $this->insertEquipmentTypeFor($this->getEmptyAccount());

        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/settings/equipment/category/' . $equipmentType->getId() . '/edit');

        $this->assertStatusCode(404, $client);
    }

    public function testTypeEditActionSavesValidSubmissionAndRedirectsToEdit(): void
    {
        $equipmentType = $this->insertEquipmentTypeFor($this->Account);
        $id = $this->idOf($equipmentType);

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/settings/equipment/category/' . $id . '/edit');
        $token = $crawler->filter('input[name="equipment_category[_token]"]')
            ->attr('value');

        $client->request('POST', '/settings/equipment/category/' . $id . '/edit', [
            'equipment_category' => [
                '_token' => $token,
                'name' => 'Updated Category Name',
                'maxKm' => '',
                'maxTime' => '45:00',
                'sport' => [$this->getDefaultAccountsRunningSport()->getId()],
            ],
        ]);

        $this->assertStatusCode(302, $client);
        $this->assertSame(
            '/settings/equipment/category/' . $id . '/edit',
            $client->getResponse()
                ->headers->get('Location')
        );

        $updated = $this->findFresh(EquipmentType::class, $id);
        $this->assertInstanceOf(EquipmentType::class, $updated);

        $this->assertSame('Updated Category Name', $updated->getName());
        $this->assertSame(2700, $updated->getMaxTime());
        $this->assertCount(1, $updated->getSport());
    }

    public function testDeleteEquipmentTypeActionRedirectsToOverviewForInvalidCsrfToken(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('POST', '/settings/equipment/category/1/delete', [
            '_token' => 'invalid-token',
        ]);

        $this->assertStatusCode(302, $client);
        $this->assertSame(
            '/settings/equipment',
            $client->getResponse()
                ->headers->get('Location')
        );
    }

    public function testDeleteEquipmentTypeActionThrowsNotFoundForUnknownIdWithValidToken(): void
    {
        [$client, $token] = $this->createAuthenticatedClientWithDeleteEquipmentCategoryCsrfToken();

        $client->request('POST', '/settings/equipment/category/314159/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(404, $client);
    }

    public function testDeleteEquipmentTypeActionThrowsNotFoundForWrongAccountWithValidToken(): void
    {
        $equipmentType = $this->insertEquipmentTypeFor($this->getEmptyAccount());

        [$client, $token] = $this->createAuthenticatedClientWithDeleteEquipmentCategoryCsrfToken();

        $client->request('POST', '/settings/equipment/category/' . $equipmentType->getId() . '/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(404, $client);
    }

    public function testDeleteEquipmentTypeActionRemovesEntryForCorrectAccountWithValidToken(): void
    {
        $equipmentType = $this->insertEquipmentTypeFor($this->Account);
        $id = $this->idOf($equipmentType);

        [$client, $token] = $this->createAuthenticatedClientWithDeleteEquipmentCategoryCsrfToken();

        $client->request('POST', '/settings/equipment/category/' . $id . '/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(302, $client);
        $this->assertSame(
            '/settings/equipment',
            $client->getResponse()
                ->headers->get('Location')
        );
        $this->assertNull($this->findFresh(EquipmentType::class, $id));
    }

    public function testEquipmentAddActionThrowsNotFoundForUnknownTypeId(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/settings/equipment/add/314159');

        $this->assertStatusCode(404, $client);
    }

    public function testEquipmentAddActionThrowsNotFoundForWrongAccountType(): void
    {
        $equipmentType = $this->insertEquipmentTypeFor($this->getEmptyAccount());

        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/settings/equipment/add/' . $equipmentType->getId());

        $this->assertStatusCode(404, $client);
    }

    public function testEquipmentAddActionSavesValidSubmissionAndRedirectsToCategoryEdit(): void
    {
        $equipmentType = $this->insertEquipmentTypeFor($this->Account);
        $typeId = $this->idOf($equipmentType);

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/settings/equipment/add/' . $typeId);
        $this->assertCount(1, $crawler->filter('main#page form[name="equipment"]:not(.ajax)'));
        $this->assertSame('2027-01-01', $crawler->filter('input[name="equipment[dateStart]"]')->attr('value'));
        $token = $crawler->filter('input[name="equipment[_token]"]')
            ->attr('value');

        $client->request('POST', '/settings/equipment/add/' . $typeId, [
            'equipment' => [
                '_token' => $token,
                'name' => 'New Shoes',
                'additionalKm' => '10',
                'dateStart' => '2026-01-01',
                'dateEnd' => '',
                'notes' => 'created by testEquipmentAddActionSavesValidSubmissionAndRedirectsToCategoryEdit',
            ],
        ]);

        $this->assertStatusCode(302, $client);
        $this->assertSame(
            '/settings/equipment/category/' . $typeId . '/edit',
            $client->getResponse()
                ->headers->get('Location')
        );

        $this->getEntityManager()->clear();

        $newEquipment = $this->EquipmentRepository->findForTypeId($typeId, $this->Account);

        $this->assertCount(1, $newEquipment);
        $this->assertSame('New Shoes', $newEquipment[0]->getName());
        $this->assertGreaterThan(0, $newEquipment[0]->getAdditionalKm());
        $this->assertSame(
            'created by testEquipmentAddActionSavesValidSubmissionAndRedirectsToCategoryEdit',
            $newEquipment[0]->getNotes()
        );
        $this->assertTrue($newEquipment[0]->isActive());
        $this->assertInstanceOf(DateTimeImmutable::class, $newEquipment[0]->getDateStart());
        $this->assertSame('2026-01-01', $newEquipment[0]->getDateStart()->format('Y-m-d'));
        $this->assertNull($newEquipment[0]->getDateEnd());
    }

    public function testEquipmentAddActionRerendersFormInsteadOfCrashingWhenAdditionalKmIsEmpty(): void
    {
        $equipmentType = $this->insertEquipmentTypeFor($this->Account);
        $typeId = $this->idOf($equipmentType);

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/settings/equipment/add/' . $typeId);
        $token = $crawler->filter('input[name="equipment[_token]"]')
            ->attr('value');

        $client->request('POST', '/settings/equipment/add/' . $typeId, [
            'equipment' => [
                '_token' => $token,
                'name' => 'Incomplete Shoes',
                'additionalKm' => '',
                'dateStart' => '2026-01-01',
                'dateEnd' => '',
                'notes' => '',
            ],
        ]);

        $this->assertStatusCode(200, $client);

        $this->getEntityManager()->clear();

        $this->assertCount(0, $this->EquipmentRepository->findForTypeId($typeId, $this->Account));
    }

    public function testEquipmentEditActionThrowsNotFoundForUnknownId(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/settings/equipment/314159/edit');

        $this->assertStatusCode(404, $client);
    }

    public function testEquipmentEditActionThrowsNotFoundForWrongAccount(): void
    {
        $equipmentType = $this->insertEquipmentTypeFor($this->getEmptyAccount());
        $equipment = $this->insertEquipmentFor($this->getEmptyAccount(), $equipmentType);

        $client = $this->makeAuthenticatedClient();
        $client->request('GET', '/settings/equipment/' . $equipment->getId() . '/edit');

        $this->assertStatusCode(404, $client);
    }

    public function testEquipmentEditActionSavesValidSubmissionAndRedirectsToCategoryEdit(): void
    {
        $equipmentType = $this->insertEquipmentTypeFor($this->Account);
        $equipment = $this->insertEquipmentFor($this->Account, $equipmentType);
        $equipment->setDateStart(new DateTimeImmutable('2024-03-31'));
        $this->EquipmentRepository->save($equipment);
        $id = $this->idOf($equipment);

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/settings/equipment/' . $id . '/edit');
        $this->assertSame('2024-03-31', $crawler->filter('input[name="equipment[dateStart]"]')->attr('value'));
        $token = $crawler->filter('input[name="equipment[_token]"]')
            ->attr('value');

        $client->request('POST', '/settings/equipment/' . $id . '/edit', [
            'equipment' => [
                '_token' => $token,
                'name' => 'Updated Shoes',
                'additionalKm' => '15',
                'dateStart' => '2026-01-01',
                'dateEnd' => '2026-12-31',
                'notes' => 'updated by testEquipmentEditActionSavesValidSubmissionAndRedirectsToCategoryEdit',
            ],
        ]);

        $this->assertStatusCode(302, $client);
        $this->assertSame(
            '/settings/equipment/category/' . $equipmentType->getId() . '/edit',
            $client->getResponse()
                ->headers->get('Location')
        );

        $updated = $this->findFresh(Equipment::class, $id);
        $this->assertInstanceOf(Equipment::class, $updated);

        $this->assertSame('Updated Shoes', $updated->getName());
        $this->assertGreaterThan(0, $updated->getAdditionalKm());
        $this->assertSame(
            'updated by testEquipmentEditActionSavesValidSubmissionAndRedirectsToCategoryEdit',
            $updated->getNotes()
        );
        $this->assertFalse($updated->isActive());
        $this->assertInstanceOf(DateTimeImmutable::class, $updated->getDateStart());
        $this->assertInstanceOf(DateTimeImmutable::class, $updated->getDateEnd());
        $this->assertSame('2026-01-01', $updated->getDateStart()->format('Y-m-d'));
        $this->assertSame('2026-12-31', $updated->getDateEnd()->format('Y-m-d'));
    }

    public function testEquipmentEditActionRerendersFormInsteadOfCrashingWhenAdditionalKmIsEmpty(): void
    {
        $equipmentType = $this->insertEquipmentTypeFor($this->Account);
        $equipment = $this->insertEquipmentFor($this->Account, $equipmentType);
        $id = $this->idOf($equipment);

        $client = $this->makeAuthenticatedClient();
        $crawler = $client->request('GET', '/settings/equipment/' . $id . '/edit');
        $this->assertSame('', $crawler->filter('input[name="equipment[dateStart]"]')->attr('value') ?? '');
        $token = $crawler->filter('input[name="equipment[_token]"]')
            ->attr('value');

        $client->request('POST', '/settings/equipment/' . $id . '/edit', [
            'equipment' => [
                '_token' => $token,
                'name' => 'Should not be saved',
                'additionalKm' => '',
                'dateStart' => '2026-01-01',
                'dateEnd' => '',
                'notes' => '',
            ],
        ]);

        $this->assertStatusCode(200, $client);
        $this->assertSame('Test Equipment', $this->findFresh(Equipment::class, $id)?->getName());
    }

    public function testDeleteEquipmentActionRedirectsToOverviewForInvalidCsrfToken(): void
    {
        $client = $this->makeAuthenticatedClient();
        $client->request('POST', '/settings/equipment/1/delete', [
            '_token' => 'invalid-token',
        ]);

        $this->assertStatusCode(302, $client);
        $this->assertSame(
            '/settings/equipment',
            $client->getResponse()
                ->headers->get('Location')
        );
    }

    public function testDeleteEquipmentActionThrowsNotFoundForUnknownIdWithValidToken(): void
    {
        [$client, $token] = $this->createAuthenticatedClientWithDeleteEquipmentCsrfToken();

        $client->request('POST', '/settings/equipment/314159/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(404, $client);
    }

    public function testDeleteEquipmentActionThrowsNotFoundForWrongAccountWithValidToken(): void
    {
        $equipmentType = $this->insertEquipmentTypeFor($this->getEmptyAccount());
        $equipment = $this->insertEquipmentFor($this->getEmptyAccount(), $equipmentType);

        [$client, $token] = $this->createAuthenticatedClientWithDeleteEquipmentCsrfToken();

        $client->request('POST', '/settings/equipment/' . $equipment->getId() . '/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(404, $client);
    }

    public function testDeleteEquipmentActionRemovesEntryAndRedirectsForCorrectAccountWithValidToken(): void
    {
        $equipmentType = $this->insertEquipmentTypeFor($this->Account);
        $equipment = $this->insertEquipmentFor($this->Account, $equipmentType);
        $id = $this->idOf($equipment);

        [$client, $token] = $this->createAuthenticatedClientWithDeleteEquipmentCsrfToken();

        $client->request('POST', '/settings/equipment/' . $id . '/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(302, $client);
        $this->assertSame(
            '/settings/equipment/category/' . $equipmentType->getId() . '/edit',
            $client->getResponse()
                ->headers->get('Location')
        );
        $this->assertNull($this->findFresh(Equipment::class, $id));
    }
}
