<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form\Settings;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;

/**
 * @extends AbstractType<array{password: string|null}>
 */
class DeleteAccountType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('password', PasswordType::class, [
            'required' => false,
            'label' => 'Enter your current password',
            'constraints' => new UserPassword(message: 'Please enter your current password'),
            'attr' => [
                'autofocus' => true,
                'autocomplete' => 'current-password',
            ],
        ]);
    }
}
