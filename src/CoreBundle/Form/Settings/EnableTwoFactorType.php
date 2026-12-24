<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form\Settings;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @extends AbstractType<array{code: string|null}>
 */
class EnableTwoFactorType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('code', TextType::class, [
            'label' => 'Code from your app',
            'constraints' => new NotBlank(),
            'attr' => [
                'autofocus' => true,
                'autocomplete' => 'one-time-code',
                'inputmode' => 'numeric',
            ],
        ]);
    }
}
