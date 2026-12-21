<?php

namespace Runalyze\Bundle\CoreBundle\Form\Type;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use LogicException;
use Runalyze\Bundle\CoreBundle\Entity\Equipment;
use Runalyze\Bundle\CoreBundle\Entity\EquipmentType;
use Runalyze\Bundle\CoreBundle\Form\AbstractTokenStorageAwareType;
use Runalyze\Bundle\CoreBundle\Form\ConfigurationManagerAwareTrait;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * @extends AbstractTokenStorageAwareType<Collection<int, Equipment>|null>
 * @implements DataTransformerInterface<Collection<int, Equipment>|null, array<int|string, Equipment|Collection<int, Equipment>|null>|null>
 */
class ActivityEquipmentType extends AbstractTokenStorageAwareType implements DataTransformerInterface
{
    use ConfigurationManagerAwareTrait;

    public function __construct(TokenStorageInterface $tokenStorage, ConfigurationManager $configurationManager)
    {
        parent::__construct($tokenStorage);
        $this->ConfigurationManager = $configurationManager;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $equipmentCategories = $this->getAccount()
            ->getEquipmentTypes();
        $accountEquipment = $this->getConfigurationList()
            ->getActivityForm()
            ->getDatabaseOrderForEquipment()
            ->sortCollection(
                $this->getAccount()
                    ->getEquipment()
            );

        $equipment = [];
        /** @var Equipment $acEqp */
        foreach ($accountEquipment as $acEqp) {
            $equipment[$this->getChildName($acEqp->getType())][] = $acEqp;
        }

        /** @var EquipmentType $category */
        foreach ($equipmentCategories as $category) {
            $childName = $this->getChildName($category);

            if (isset($equipment[$childName])) {
                $isSingleChoice = $category->getInput() == EquipmentType::CHOICE_SINGLE;

                $builder->add($childName, EntityType::class, [
                    'class' => Equipment::class,
                    'choices' => $equipment[$childName],
                    'choice_label' => 'name',
                    'choice_attr' => fn (Equipment $eqp, $key, $index): array => $this->getChoiceAttributesForEquipment($eqp),
                    'choice_translation_domain' => false,
                    'translation_domain' => false,
                    'label' => $category->getName(),
                    'multiple' => ! $isSingleChoice,
                    'expanded' => ! $isSingleChoice,
                    'required' => false,
                ]);
            }
        }

        $builder->addViewTransformer($this);
    }

    /**
     * @return array<int|string, Equipment|Collection<int, Equipment>>|null
     */
    public function transform(mixed $value): ?array
    {
        if (! ($value instanceof Collection)) {
            return null;
        }

        $categories = [];

        foreach ($value as $equipment) {
            $childName = $this->getChildName($equipment->getType());

            if ($equipment->getType()->getInput() == EquipmentType::CHOICE_SINGLE) {
                $categories[$childName] = $equipment;
            } else {
                $categories[$childName] ??= new ArrayCollection();
                $categories[$childName][] = $equipment;
            }
        }

        return $categories;
    }

    /**
     * @return Collection<int, Equipment>
     */
    public function reverseTransform(mixed $value): Collection
    {
        $equipment = new ArrayCollection();

        if (is_array($value)) {
            foreach ($value as $subValue) {
                if ($subValue instanceof Collection) {
                    foreach ($subValue as $object) {
                        $equipment->add($object);
                    }
                } elseif ($subValue !== null) {
                    $equipment->add($subValue);
                }
            }
        }

        return $equipment;
    }

    /**
     * @throws LogicException if the equipment type has not been persisted
     */
    private function getChildName(EquipmentType $type): string
    {
        return (string) ($type->getId() ?? throw new LogicException('The equipment type has not been persisted.'));
    }

    /**
     * @return array<string, string>
     */
    protected function getChoiceAttributesForEquipment(Equipment $equipment): array
    {
        return [
            'data-start' => $equipment->getDateStart()?->format('Y-m-d') ?? '',
            'data-end' => $equipment->getDateEnd()?->format('Y-m-d') ?? '',
        ];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
        ]);
    }
}
