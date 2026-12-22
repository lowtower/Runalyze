<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Repository;

use Doctrine\ORM\Mapping\ToOneOwningSideMapping;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Conf;
use Runalyze\Bundle\CoreBundle\Entity\Equipment;
use Runalyze\Bundle\CoreBundle\Entity\EquipmentType;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Tag;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Entity\Type;

#[Group('requiresDoctrine')]
final class DeleteRulesTest extends AbstractRepositoryTestCase
{
    public function testDeletingAnAccountDeletesAllOfItsData(): void
    {
        $manager = $this->getEntityManager();
        $account = $this->getDefaultAccount()
            ->setDeletionHash('delete-me');
        $this->persistActivityWithRelatedData($account);
        $accountId = $account->requireId();
        $manager->flush();
        $manager->clear();

        $this->assertGreaterThan(0, $this->rowsOfAccount(Training::class, $accountId));

        $this->assertTrue($manager->getRepository(Account::class)->deleteByHash('delete-me'));

        foreach ($this->entitiesOwnedByAnAccount() as $entity) {
            $this->assertSame(0, $this->rowsOfAccount($entity, $accountId), $entity);
        }
    }

    public function testDeletingAnEquipmentTypeKeepsTheSport(): void
    {
        $manager = $this->getEntityManager();
        $account = $this->getDefaultAccount();
        $equipmentType = new EquipmentType()->setAccount($account)->setName('Skis');
        $equipment = new Equipment()->setAccount($account)->setType($equipmentType)->setName('Touring skis');
        $sport = new Sport()->setAccount($account)->setName('Ski touring')->setMainEquipmenttype($equipmentType);
        $equipmentType->addSport($sport);
        $manager->persist($equipmentType);
        $manager->persist($equipment);
        $manager->persist($sport);
        $manager->flush();
        $equipmentId = $equipment->getId();
        $sportId = $sport->getId();
        $manager->clear();

        $equipmentType = $manager->find(EquipmentType::class, $equipmentType->getId());
        $this->assertInstanceOf(EquipmentType::class, $equipmentType);
        $manager->getRepository(EquipmentType::class)->remove($equipmentType);
        $manager->clear();

        $this->assertNull($manager->find(Equipment::class, $equipmentId));
        $this->assertNull($manager->find(Sport::class, $sportId)?->getMainEquipmenttype());
        $this->assertInstanceOf(Sport::class, $manager->find(Sport::class, $sportId));
    }

    public function testDeletingASportDeletesItsActivityTypes(): void
    {
        $manager = $this->getEntityManager();
        $account = $this->getDefaultAccount();
        $sport = new Sport()->setAccount($account)->setName('Ski touring');
        $type = new Type()->setAccount($account)->setSport($sport)->setName('Night tour');
        $manager->persist($sport);
        $manager->persist($type);
        $manager->flush();
        $sport->setDefaultType($type);
        $manager->flush();
        $sportId = $sport->getId();
        $typeId = $type->getId();
        $manager->clear();

        $sport = $manager->find(Sport::class, $sportId);
        $this->assertInstanceOf(Sport::class, $sport);
        $manager->getRepository(Sport::class)->remove($sport);
        $manager->clear();

        $this->assertNull($manager->find(Sport::class, $sportId));
        $this->assertNull($manager->find(Type::class, $typeId));
    }

    private function persistActivityWithRelatedData(Account $account): void
    {
        $manager = $this->getEntityManager();
        $activity = $this->getActivityForDefaultAccount(1_700_000_000, distance: 1.0);
        $equipmentType = $activity->getSport()
            ->getMainEquipmenttype();
        $this->assertInstanceOf(EquipmentType::class, $equipmentType);

        $equipment = new Equipment()->setAccount($account)->setType($equipmentType)->setName('Trail shoes');
        $tag = new Tag()->setAccount($account)->setTag('trail');
        $route = new Route()->setAccount($account)->setName('Park');
        $activity->setRoute($route)
            ->addEquipment($equipment)
            ->addTag($tag);
        $trackdata = new Trackdata()->setAccount($account)->setActivity($activity)->setTime([10, 20]);

        foreach ([$equipment, $tag, $route, $activity, $trackdata] as $entity) {
            $manager->persist($entity);
        }

        $manager->persist(new Conf()->setAccount($account)->setCategory('general')->setKey('DISTANCE_UNIT_SYSTEM')->setValue('metric'));
        $manager->flush();
    }

    /**
     * @return list<class-string>
     */
    private function entitiesOwnedByAnAccount(): array
    {
        $entities = [];

        foreach ($this->getEntityManager()->getMetadataFactory()->getAllMetadata() as $metadata) {
            $mapping = $metadata->associationMappings['account'] ?? null;

            if ($mapping instanceof ToOneOwningSideMapping && $mapping->targetEntity === Account::class) {
                $entities[] = $metadata->getName();
            }
        }

        $this->assertCount(16, $entities);

        return $entities;
    }

    /**
     * @param class-string $entity
     */
    private function rowsOfAccount(string $entity, int $accountId): int
    {
        return (int) $this->getEntityManager()
            ->createQueryBuilder()
            ->select('COUNT(e.account)')
            ->from($entity, 'e')
            ->where('e.account = :account')
            ->setParameter('account', $accountId)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
