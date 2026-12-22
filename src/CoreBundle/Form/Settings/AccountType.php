<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form\Settings;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\SupportedLocales;
use Runalyze\Profile\Athlete\Gender;
use Runalyze\Timezone;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends AbstractType<Account>
 */
class AccountType extends AbstractType
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly SupportedLocales $supportedLocales,
        private readonly ClockInterface $clock
    ) {}

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('username', TextType::class, [
                'disabled' => true,
            ])
            ->add('name', TextType::class, [
                'required' => false,
                'empty_data' => '',
            ])
            ->add('mail', EmailType::class, [
                'disabled' => true,
                'label' => 'Mail',
            ])
            ->add('language', ChoiceType::class, [
                'choices' => $this->supportedLocales->getChoices(),
                'label' => 'Language',
            ])
            ->add('timezone', ChoiceType::class, [
                'choices' => Timezone::getChoices(),
                'choice_translation_domain' => false,
                'label' => 'Timezone',
            ])
            ->add('gender', ChoiceType::class, [
                'choices' => Gender::getChoices($this->translator),
                'choice_translation_domain' => false,
            ])
            ->add('birthyear', IntegerType::class, [
                'attr' => [
                    'min' => 1900,
                    'max' => date('Y', $this->clock->now()->getTimestamp()),
                ],
                'required' => false,
                'label' => 'Year of birth',
            ])
            ->add('allow_support', ChoiceType::class, [
                'choices' => [
                    'Yes' => true,
                    'No' => false,
                ],
                'label' => 'Allow access for support',
            ])
            ->add('allow_mails', ChoiceType::class, [
                'choices' => [
                    'Yes' => true,
                    'No' => false,
                ],
                'label' => 'Email me',
            ])
            ->add('reset_configuration', CheckboxType::class, [
                'required' => false,
                'mapped' => false,
                'empty_data' => null,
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
