<?php

declare(strict_types=1);

namespace App\Form\Settings;

use App\Component\Date\CalendarNames;
use App\Component\Sport\CalendarView;
use App\Component\Sport\InternalSport;
use App\Component\Sport\Profile\SportProfileFactory;
use App\Component\Unit\PaceUnit;
use App\Entity\Account;
use App\Entity\EquipmentType;
use App\Entity\Sport;
use App\Entity\Type;
use App\Form\Type\EnergyKcalType;
use App\Form\Type\HeartRateType;
use App\Form\Type\HrZoneBoundType;
use App\Form\Type\PaceZoneType;
use App\Repository\EquipmentTypeRepository;
use App\Repository\SportRepository;
use App\Repository\TypeRepository;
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
use Symfony\Component\Validator\Constraints\Unique;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends AbstractType<Sport>
 */
class SportType extends AbstractType
{
    private const array ICON_CLASSES = [
        'icons8-Sports-Mode',
        'icons8-Running',
        'icons8-Regular-Biking',
        'icons8-Swimming',
        'icons8-Yoga',
        'icons8-Climbing',
        'icons8-Dancing',
        'icons8-Exercise',
        'icons8-Football',
        'icons8-Guru',
        'icons8-Handball',
        'icons8-Mountain-Biking',
        'icons8-Paddling',
        'icons8-Pilates',
        'icons8-Pushups',
        'icons8-Roller-Skating',
        'icons8-Rowing',
        'icons8-Time-Trial-Biking',
        'icons8-Trekking',
        'icons8-Walking',
        'icons8-Weightlift',
        'icons8-skiing',
        'icons8-Mountaineering',
        'icons8-SnowShoeing',
        'icons8-CrossCountrySkiing',
        'icons8-Boating',
        'icons8-Rock-Climbing',
        'icons8-Golf',
        'icons8-Kayaking',
        'icons8-SnowBoarding',
        'icons8-Surfing',
        'icons8-WindSurfing',
        'icons8-Tennis',
        'icons8-Free-Swimming',
        'icons8-Bouldern',
    ];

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
        $isRunning = $sport->getInternalSportId() == InternalSport::Running->value;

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
                'choices' => array_combine(self::ICON_CLASSES, self::ICON_CLASSES),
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
                'choices' => array_column(array_map(static fn (PaceUnit $unit): array => [$unit->getAppendix(), $unit->value], PaceUnit::cases()), 1, 0),
                'choice_translation_domain' => false,
                'label' => 'Speed unit',
            ])
            ->add('short', ChoiceType::class, [
                'choices' => [
                    CalendarView::CompleteRow->trans($this->translator) => false,
                    CalendarView::OnlyIcon->trans($this->translator) => true,
                ],
                'choice_translation_domain' => false,
                'label' => 'Calendar view',
            ])
            ->add('isMain', ChoiceType::class, [
                'choices' => [
                    $this->translator->trans('Alternative sport') => false,
                    $this->translator->trans('Main Sport') => true,
                ],
                'choice_translation_domain' => false,
                'label' => 'Sport relevance',
            ])
            ->add('seasonStart', ChoiceType::class, [
                'choices' => range(1, 12),
                'choice_label' => fn (int $month): string => CalendarNames::month($this->translator, $month),
                'choice_translation_domain' => false,
                'label' => 'First month of the season',
            ])
            ->add('firstThreshold', HeartRateType::class, [
                'required' => false,
                'label' => 'First threshold',
            ])
            ->add('secondThreshold', HeartRateType::class, [
                'required' => false,
                'label' => 'Second threshold',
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
            $builder->add('paceZones', CollectionType::class, [
                'required' => false,
                'entry_type' => PaceZoneType::class,
                'entry_options' => [
                    // The zones keep the unit of the page, even if the unit of the sport is changed at the same time.
                    'unit' => $sport->getSpeedUnit(),
                    'label' => false,
                ],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'error_bubbling' => false,
                'constraints' => [new Unique(message: $this->translator->trans('Each pace zone needs a different pace.'), fields: ['pace'])],
            ]);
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

        if (isset($choicesWithIdsAsKeys[InternalSport::Generic->value])) {
            unset($choicesWithIdsAsKeys[InternalSport::Generic->value]);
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
