<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form\Settings;

use Runalyze\Bundle\CoreBundle\Component\Sport\Profile\SportProfileFactory;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\EquipmentType;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Type;
use Runalyze\Bundle\CoreBundle\Form\Type\EnergyKcalType;
use Runalyze\Bundle\CoreBundle\Form\Type\HeartRateType;
use Runalyze\Bundle\CoreBundle\Form\Type\HrZoneBoundType;
use Runalyze\Bundle\CoreBundle\Repository\EquipmentTypeRepository;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Repository\TypeRepository;
use Runalyze\Profile\Sport\Icon\SportIconProfile;
use Runalyze\Profile\Sport\Settings\SportRelevanceProfile;
use Runalyze\Profile\Sport\SportProfile;
use Runalyze\Profile\View\DataBrowserRowProfile;
use RuntimeException;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends AbstractType<Sport>
 */
class SportType extends AbstractType
{
    public function __construct(
        protected TypeRepository $TypeRepository,
        protected SportRepository $SportRepository,
        protected EquipmentTypeRepository $EquipmentTypeRepository,
        protected TokenStorageInterface $TokenStorageInterface,
        private readonly TranslatorInterface $translator
    ) {}

    /**
     * @throws RuntimeException if no account is associated with the current security token
     */
    protected function getAccount(): Account
    {
        $account = $this->TokenStorageInterface->getToken() instanceof \Symfony\Component\Security\Core\Authentication\Token\TokenInterface ? $this->TokenStorageInterface->getToken()
            ->getUser() : null;

        if (! ($account instanceof Account)) {
            throw new RuntimeException('Sport type must have a valid account token.');
        }

        return $account;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Sport $sport */
        $sport = $builder->getData();
        $usedInternalSportIds = $this->SportRepository->getUsedInternalSportIdsFor($this->getAccount());
        $isRunning = $sport->getInternalSportId() == SportProfile::RUNNING;

        if ($sport->getId() !== null) {
            $activityTypes = $this->TypeRepository->findAllFor($this->getAccount(), $sport);
            $equipmentTypes = $sport->hasEquipmentTypes() ? $sport->getEquipmentTypes() : [];
        } else {
            $activityTypes = [];
            $equipmentTypes = [];
        }

        $builder
            ->add('name', TextType::class, [
                'label' => 'Name',
                'required' => true,
                'attr' => [
                    'autofocus' => true,
                ],
                'constraints' => [
                    new NotBlank(message: 'Please enter a name.'),
                ],
            ])
            ->add('img', ChoiceType::class, [
                'choices' => SportIconProfile::getChoices(),
                'choice_translation_domain' => false,
                'label' => 'Icon',
            ])
            ->add('power', CheckboxType::class, [
                'required' => false,
            ])
            ->add('outside', CheckboxType::class, [
                'required' => false,
            ])
            ->add('distances', CheckboxType::class, [
                'required' => false,
                'label' => 'Has a distance',
            ])
            ->add('defaultPrivacy', ChoiceType::class, [
                'required' => true,
                'label' => 'Default privacy',
                'choices' => [
                    'private' => true,
                    'public' => false,
                ],
            ])
            ->add('kcal', EnergyKcalType::class, [
                'attr' => [
                    'min' => 1,
                    'max' => 10000,
                ],
                'required' => false,
                'label' => 'kcal/h',
            ])
            ->add('HFavg', HeartRateType::class, [
                'attr' => [
                    'min' => 40,
                    'max' => 255,
                ],
                'required' => false,
                'label' => 'avg. HR',
            ])
            ->add('speed', ChoiceType::class, [
                'choices' => array_column(array_map(static fn (PaceUnit $unit): array => [$unit->getLabel(), $unit->value], PaceUnit::cases()), 1, 0),
                'choice_translation_domain' => false,
                'label' => 'Speed unit',
            ])
            ->add('short', ChoiceType::class, [
                'choices' => DataBrowserRowProfile::getChoicesWithoutParent($this->translator),
                'choice_translation_domain' => false,
                'label' => 'Calendar view',
            ])
            ->add('isMain', ChoiceType::class, [
                'choices' => SportRelevanceProfile::getChoices($this->translator),
                'choice_translation_domain' => false,
                'label' => 'Sport relevance',
            ])
            ->add('hrZoneBounds', CollectionType::class, [
                'required' => true,
                'entry_type' => HrZoneBoundType::class,
                'mapped' => true,
                'prototype' => true,
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
            ]);

        if ($sport->getId() !== null) {
            $builder->add('internalSportId', ChoiceType::class, [
                'required' => false,
                'choices' => $this->getFilteredChoicesForInternalSportId($usedInternalSportIds, $sport),
                'choice_translation_domain' => false,
                'placeholder' => 'None (custom sport)',
                'label' => 'Internal sport',
                'disabled' => $isRunning,
            ]);
        }

        if (! empty($equipmentTypes)) {
            $builder->add('mainEquipmenttype', EntityType::class, [
                'class' => EquipmentType::class,
                'required' => false,
                'choices' => $equipmentTypes,
                'choice_label' => 'name',
                'choice_translation_domain' => false,
                'label' => 'Main equipment',
            ]);
        }

        if ($activityTypes !== []) {
            $builder->add('defaultType', EntityType::class, [
                'class' => Type::class,
                'required' => false,
                'choices' => $activityTypes,
                'choice_label' => 'name',
                'choice_translation_domain' => false,
                'placeholder' => 'None',
                'label' => 'Default activity type',
            ]);
        }
    }

    /**
     * @param array<int|numeric-string> $usedInternalIds
     * @return array<string, int>
     */
    protected function getFilteredChoicesForInternalSportId(array $usedInternalIds, ?Sport $sport = null): array
    {
        $choicesWithIdsAsKeys = array_flip(SportProfileFactory::getChoices($this->translator));

        foreach ($usedInternalIds as $id) {
            if (! $sport instanceof Sport || $sport->getInternalSportId() != $id) {
                unset($choicesWithIdsAsKeys[$id]);
            }
        }

        if (isset($choicesWithIdsAsKeys[SportProfile::GENERIC])) {
            unset($choicesWithIdsAsKeys[SportProfile::GENERIC]);
        }

        return array_flip($choicesWithIdsAsKeys);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Sport::class,
        ]);
    }
}
