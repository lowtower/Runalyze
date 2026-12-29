<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Account;
use App\Entity\Equipment;
use App\Entity\Sport;
use App\Form\Type\DistanceType;
use App\Repository\EquipmentTypeRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends AbstractType<Equipment>
 */
class EquipmentType extends AbstractType
{
    public function __construct(
        protected EquipmentTypeRepository $EquipmentRepository,
        protected TokenStorageInterface $TokenStorageInterface,
        private readonly TranslatorInterface $translator
    ) {}

    /**
     * @throws \RuntimeException
     */
    protected function getAccount(): Account
    {
        $account = $this->TokenStorageInterface->getToken() instanceof TokenInterface ? $this->TokenStorageInterface->getToken()
            ->getUser() : null;

        if (! ($account instanceof Account)) {
            throw new \RuntimeException('Equipment type must have a valid account token.');
        }

        return $account;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Equipment $equipment */
        $equipment = $builder->getData();

        $builder
            ->add('name', TextType::class, [
                'label' => 'Name',
                'required' => true,
                'attr' => [
                    'autofocus' => true,
                ],
            ])
            ->add('additionalKm', DistanceType::class, [
                'label' => 'prev. distance',
                'required' => true,
                'constraints' => [
                    new NotBlank(),
                ],
            ])
            ->add('dateStart', DateType::class, [
                'label' => 'Start of use',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'attr' => [
                    'class' => 'small-size',
                ],
            ])
            ->add('dateEnd', DateType::class, [
                'label' => 'End of use',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'attr' => [
                    'class' => 'small-size',
                ],
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Notes',
                'required' => false,
                'empty_data' => '',
                'attr' => [
                    'class' => 'fullwidth',
                ],
            ])
            // #TSC allow only sports from the type
            ->add('sport', EntityType::class, [
                'class' => Sport::class,
                'choices' => $equipment->getType()
                    ->getSport(),
                'choice_label' => 'name',
                'label' => 'Assigned sports',
                'attr' => [
                    'class' => 'full-size',
                    'data-runalyze-multi-select' => '',
                    'data-placeholder' => $this->translator->trans('Choose sport(s)'),
                ],
                'multiple' => true,
                'required' => false,
                'expanded' => false,
            ]);

        if ($equipment->getId() === null) {
            $builder
                ->add('type', ChoiceType::class, [
                    'choices' => $this->EquipmentRepository->findAllFor($this->getAccount()),
                    'choice_label' => 'name',
                    'choice_value' => 'getId',
                    'choice_translation_domain' => false,
                    'label' => 'Category',
                    'disabled' => true,
                ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Equipment::class,
        ]);
    }
}
