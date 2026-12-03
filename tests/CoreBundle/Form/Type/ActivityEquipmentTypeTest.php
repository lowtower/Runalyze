<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Form\Type;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Entity\Equipment;
use Runalyze\Bundle\CoreBundle\Entity\EquipmentType;
use Runalyze\Bundle\CoreBundle\Form\Type\ActivityEquipmentType;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

final class ActivityEquipmentTypeTest extends TestCase
{
    public function testSingleAndMultipleEquipmentChoicesRoundTrip(): void
    {
        $singleType = $this->createStub(EquipmentType::class);
        $singleType->method('getId')->willReturn(1);
        $singleType->method('getInput')->willReturn(EquipmentType::CHOICE_SINGLE);

        $multipleType = $this->createStub(EquipmentType::class);
        $multipleType->method('getId')->willReturn(2);
        $multipleType->method('getInput')->willReturn(EquipmentType::CHOICE_MULTIPLE);

        $single = new Equipment()->setType($singleType);
        $firstMultiple = new Equipment()->setType($multipleType);
        $secondMultiple = new Equipment()->setType($multipleType);
        $equipment = [$single, $firstMultiple, $secondMultiple];
        $formType = new ActivityEquipmentType(new TokenStorage(), $this->createStub(ConfigurationManager::class));

        $choices = $formType->transform(new ArrayCollection($equipment));

        $this->assertIsArray($choices);
        $this->assertSame([1, 2], array_keys($choices));
        $this->assertSame($single, $choices[1]);
        $this->assertInstanceOf(Collection::class, $choices[2]);
        $this->assertSame([$firstMultiple, $secondMultiple], $choices[2]->getValues());

        $this->assertSame($equipment, $formType->reverseTransform($choices + [
            3 => null,
        ])->getValues());
    }
}
