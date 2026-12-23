<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form\Settings;

use Runalyze\Bundle\CoreBundle\Entity\AccountApiToken;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @extends AbstractType<array{name: string|null}>
 */
class CreateApiTokenType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, [
            'label' => 'Name, e.g. of the script',
            'constraints' => [new NotBlank(), new Length(max: AccountApiToken::MAX_NAME_LENGTH)],
            'attr' => [
                'autocomplete' => 'off',
                'maxlength' => AccountApiToken::MAX_NAME_LENGTH,
            ],
        ]);
    }
}
