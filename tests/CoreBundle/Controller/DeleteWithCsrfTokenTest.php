<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Equipment;
use Runalyze\Bundle\CoreBundle\Entity\EquipmentType;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Tag;
use Runalyze\Bundle\CoreBundle\Entity\Type as ActivityType;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class DeleteWithCsrfTokenTest extends AbstractFixturesAwareWebTestCase
{
    private const string PASSWORD = 'irrelevant-for-this-test';

    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->registerUniqueAccount(self::PASSWORD);
        $this->loginClient($this->Client, $this->Account, 'default');
    }

    /**
     * @param array<string, mixed> $params
     */
    private function path(string $route, array $params = []): string
    {
        return self::getContainer()->get('router')->generate($route, $params);
    }

    /**
     * @template T of object
     * @param class-string<T> $entityClass
     * @return T
     */
    private function findSubjectByName(string $entityClass, string $name): object
    {
        $entity = $this->getEntityManager()
            ->getRepository($entityClass)
            ->findOneBy([
                'account' => $this->Account,
                'name' => $name,
            ]);
        $this->assertInstanceOf($entityClass, $entity);

        return $entity;
    }

    /**
     * @return array{class: class-string<Tag|Sport|ActivityType|EquipmentType|Equipment>, id: int, deleteRoute: string, tokenPage: ?array{0: string, 1: array<string, mixed>}, redirect: ?string}
     */
    private function createSubject(string $kind): array
    {
        $em = $this->getEntityManager();

        switch ($kind) {
            case 'tag':
                $entity = new Tag();
                $entity->setTag('csrf-test-tag');
                $entity->setAccount($this->Account);
                $em->persist($entity);
                $em->flush();

                return [
                    'class' => Tag::class,
                    'id' => $this->idOf($entity),
                    'deleteRoute' => 'settings-tags-delete',
                    'tokenPage' => ['settings-tags', []],
                    'redirect' => $this->path('settings-tags'),
                ];

            case 'sport':
                $entity = $this->findSubjectByName(Sport::class, 'Gymnastics');

                return [
                    'class' => Sport::class,
                    'id' => $this->idOf($entity),
                    'deleteRoute' => 'sport-delete',
                    'tokenPage' => ['settings-sports', []],
                    'redirect' => null,
                ];

            case 'sportType':
                $entity = $this->findSubjectByName(ActivityType::class, 'Warm-up');

                return [
                    'class' => ActivityType::class,
                    'id' => $this->idOf($entity),
                    'deleteRoute' => 'sport-type-delete',
                    'tokenPage' => null,
                    'redirect' => null,
                ];

            case 'equipmentCategory':
                $entity = $this->findSubjectByName(EquipmentType::class, 'Bikes');

                return [
                    'class' => EquipmentType::class,
                    'id' => $this->idOf($entity),
                    'deleteRoute' => 'equipment-category-delete',
                    'tokenPage' => ['equipment-overview', []],
                    'redirect' => $this->path('equipment-overview'),
                ];

            case 'equipment':
                $entity = $this->findSubjectByName(Equipment::class, 'hat');
                $categoryId = $entity->getType()->getId();

                return [
                    'class' => Equipment::class,
                    'id' => $this->idOf($entity),
                    'deleteRoute' => 'equipment-delete',
                    'tokenPage' => [
                        'equipment-category-edit', [
                            'id' => $categoryId,
                        ]],
                    'redirect' => $this->path('equipment-category-edit', [
                        'id' => $categoryId,
                    ]),
                ];
        }

        throw new \InvalidArgumentException('Unknown kind: ' . $kind);
    }

    /**
     * Reads the token from the delete form on the overview page, like a browser would.
     *
     * @param array<string, mixed> $subject
     */
    private function fetchValidToken(array $subject): string
    {
        [$route, $params] = $subject['tokenPage'];

        $crawler = $this->Client->request('GET', $this->path($route, $params));
        $this->assertStatusCode(200, $this->Client);

        $deletePath = $this->path($subject['deleteRoute'], [
            'id' => $subject['id'],
        ]);
        $input = $crawler->filter('form[method="post"][action$="' . $deletePath . '"] input[name="_token"]');
        $this->assertGreaterThan(0, $input->count(), 'No delete form found for ' . $deletePath);

        return (string) $input->first()->attr('value');
    }

    /**
     * @param array<string, mixed> $subject
     */
    private function requestDelete(array $subject, ?string $token, string $method = 'POST'): void
    {
        $this->Client->request($method, $this->path($subject['deleteRoute'], [
            'id' => $subject['id'],
        ]), $token === null ? [] : [
            '_token' => $token,
        ]);
    }

    /**
     * @param array{class: class-string<Tag|Sport|ActivityType|EquipmentType|Equipment>, id: int, deleteRoute: string, tokenPage: ?array{0: string, 1: array<string, mixed>}, redirect: ?string} $subject
     */
    private function entityExists(array $subject): bool
    {
        $em = $this->getEntityManager();
        $em->clear();

        return $em->find($subject['class'], $subject['id']) !== null;
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function kindsWithTokenPage(): iterable
    {
        foreach (['tag', 'sport', 'equipmentCategory', 'equipment'] as $kind) {
            yield $kind => [$kind];
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function allKinds(): iterable
    {
        yield from self::kindsWithTokenPage();
        yield 'sportType' => ['sportType'];
    }

    #[DataProvider('kindsWithTokenPage')]
    public function testValidTokenDeletesTheEntity(string $kind): void
    {
        $subject = $this->createSubject($kind);
        $token = $this->fetchValidToken($subject);

        $this->requestDelete($subject, $token);

        $this->assertTrue($this->Client->getResponse()->isRedirection());
        $this->assertFalse($this->entityExists($subject), 'The entity should be deleted.');

        if ($subject['redirect'] !== null) {
            $this->assertNotEmpty($subject['redirect']);
            $this->assertStringEndsWith($subject['redirect'], (string) $this->Client->getResponse()->headers->get('Location'));
        }
    }

    #[DataProvider('kindsWithTokenPage')]
    public function testGetRequestWithAValidTokenKeepsTheEntity(string $kind): void
    {
        $subject = $this->createSubject($kind);
        $token = $this->fetchValidToken($subject);

        $this->requestDelete($subject, $token, 'GET');

        $this->assertStatusCode(405, $this->Client);
        $this->assertTrue($this->entityExists($subject), 'The entity must not be deleted.');
    }

    #[DataProvider('kindsWithTokenPage')]
    public function testTokenInTheUrlIsRejected(string $kind): void
    {
        $subject = $this->createSubject($kind);
        $token = $this->fetchValidToken($subject);

        $this->Client->request('POST', $this->path($subject['deleteRoute'], [
            'id' => $subject['id'],
            '_token' => $token,
        ]));

        $this->assertTrue($this->Client->getResponse()->isRedirection());
        $this->assertTrue($this->entityExists($subject), 'The entity must not be deleted.');
    }

    #[DataProvider('allKinds')]
    public function testInvalidTokenKeepsTheEntity(string $kind): void
    {
        $subject = $this->createSubject($kind);

        $this->requestDelete($subject, 'not-a-valid-token');

        $this->assertTrue($this->Client->getResponse()->isRedirection());
        $this->assertTrue($this->entityExists($subject), 'The entity must not be deleted.');
    }

    #[DataProvider('allKinds')]
    public function testMissingTokenKeepsTheEntity(string $kind): void
    {
        $subject = $this->createSubject($kind);

        $this->requestDelete($subject, null);

        $this->assertTrue($this->Client->getResponse()->isRedirection());
        $this->assertTrue($this->entityExists($subject), 'The entity must not be deleted.');
    }

    #[DataProvider('kindsWithTokenPage')]
    public function testTokenOfAnotherDeleteActionIsRejected(string $kind): void
    {
        // A valid token for "deleteTag" must not work for any other delete action.
        $tag = $this->createSubject('tag');
        $tagToken = $this->fetchValidToken($tag);

        if ($kind === 'tag') {
            $kind = 'equipmentCategory';
        }

        $subject = $this->createSubject($kind);

        $this->requestDelete($subject, $tagToken);

        $this->assertTrue($this->entityExists($subject), 'A token with the wrong ID must not delete anything.');
    }

    public function testEquipmentDeleteWithoutLoginIsDenied(): void
    {
        $subject = $this->createSubject('equipment');

        $this->Client->getCookieJar()
            ->clear();
        $this->requestDelete($subject, 'whatever');

        $this->assertTrue($this->Client->getResponse()->isRedirection() || $this->Client->getResponse()->isClientError());
        $this->assertTrue($this->entityExists($subject));
    }
}
