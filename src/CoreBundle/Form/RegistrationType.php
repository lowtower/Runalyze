<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\IsTrue;

/**
 * @extends AbstractType<Account>
 */
class RegistrationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('username', TextType::class, [
                'required' => false,
                'attr' => [
                    'autofocus' => true,
                ],
            ])
            ->add('mail', EmailType::class, [
                'required' => false,
            ])
            ->add('plainPassword', PasswordType::class, [
                'required' => true,
                'label' => 'Password',
            ])
            ->add('termsAccepted', CheckboxType::class, [
                'mapped' => false,
                'required' => false,
                'constraints' => new IsTrue(message: 'You have to accept our terms of use'),
                'label' => 'Accept our terms of use',
            ])
            ->add('textTimezone', HiddenType::class, [
                'mapped' => false,
                'required' => false,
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
