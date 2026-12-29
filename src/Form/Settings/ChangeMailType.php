<?php

declare(strict_types=1);

namespace App\Form\Settings;

use App\Entity\Account;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @extends AbstractType<Account>
 */
class ChangeMailType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('password', PasswordType::class, [
                'required' => false,
                'label' => 'Enter your current password',
                'mapped' => false,
                'empty_data' => null,
                'constraints' => new UserPassword(message: 'Please enter your current password'),
                'attr' => [
                    'autofocus' => true,
                ],
            ])
            ->add('mail', EmailType::class, [
                'data' => '',
                'empty_data' => '',
                'constraints' => new NotBlank(),
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Account::class,
        ]);
    }
}
