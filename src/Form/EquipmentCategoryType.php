<?php

namespace App\Form;

use App\Entity\Account;
use App\Entity\EquipmentType as EntityEquipmentType;
use App\Entity\Sport;
use App\Form\Type\DistanceType;
use App\Form\Type\DurationNullableType;
use App\Repository\SportRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends AbstractType<EntityEquipmentType>
 */
class EquipmentCategoryType extends AbstractType
{
    public function __construct(
        protected SportRepository $SportRepository,
        protected TokenStorageInterface $TokenStorage,
        private readonly TranslatorInterface $translator
    ) {}

    /**
     * @throws \RuntimeException
     */
    protected function getAccount(): Account
    {
        $account = $this->TokenStorage->getToken() instanceof TokenInterface ? $this->TokenStorage->getToken()
            ->getUser() : null;

        if (! ($account instanceof Account)) {
            throw new \RuntimeException('Equipment category must have a valid account token.');
        }

        return $account;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Name',
                'required' => true,
                'attr' => [
                    'autofocus' => true,
                ],
            ])
            ->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event): void {
                $equipmentType = $event->getData();
                $form = $event->getForm();

                if (! $equipmentType || $equipmentType->getId() === null) {
                    $form->add('input', ChoiceType::class, [
                        'choices' => [
                            $this->translator->trans('Single choice') => EntityEquipmentType::CHOICE_SINGLE,
                            $this->translator->trans('Multiple choice') => EntityEquipmentType::CHOICE_MULTIPLE,
                        ],
                        'choice_translation_domain' => false,
                        'label' => 'Mode',
                    ]);
                }
            })
            ->add('maxKm', DistanceType::class, [
                'label' => 'max. Distance',
                'required' => false,
            ])
            ->add('maxTime', DurationNullableType::class, [
                'label' => 'max. Time',
                'required' => false,
                'attr' => [
                    'class' => 'medium-size',
                ],
            ])
            ->add('sport', EntityType::class, [
                'class' => Sport::class,
                'choices' => $this->SportRepository->findAllFor($this->getAccount()),
                'choice_label' => 'name',
                'label' => 'Assigned sports',
                'attr' => [
                    'class' => 'full-size',
                    'data-runalyze-multi-select' => '',
                    'data-placeholder' => $this->translator->trans('Choose sport(s)'),
                ],
                'multiple' => true,
                'required' => true,
                'expanded' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EntityEquipmentType::class,
        ]);
    }
}
