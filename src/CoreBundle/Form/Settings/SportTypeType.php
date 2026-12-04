<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form\Settings;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Type;
use Runalyze\Bundle\CoreBundle\Form\Type\HeartRateType;
use Runalyze\Profile\View\DataBrowserRowProfile;
use Runalyze\Translation\TranslatorRegistry;
use RuntimeException;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends AbstractType<Type>
 */
class SportTypeType extends AbstractType
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        protected TokenStorageInterface $TokenStorageInterface,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    /**
     * @throws RuntimeException if no account is associated with the current security token
     */
    protected function getAccount(): Account
    {
        $account = $this->TokenStorageInterface->getToken() instanceof \Symfony\Component\Security\Core\Authentication\Token\TokenInterface ? $this->TokenStorageInterface->getToken()
            ->getUser() : null;

        if (! ($account instanceof Account)) {
            throw new RuntimeException('Activity type must have a valid account token.');
        }

        return $account;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'required' => true,
                'attr' => [
                    'autofocus' => true,
                ],
                'constraints' => [
                    new NotBlank(message: 'Please enter a name.'),
                ],
            ])
            ->add('abbr', TextType::class, [
                'required' => true,
                'label' => 'Abbreviation',
                'constraints' => [
                    new NotBlank(message: 'Please enter an abbreviation.'),
                ],
            ])
            ->add('hrAvg', HeartRateType::class, [
                'attr' => [
                    'min' => 40,
                    'max' => 255,
                ],
                'required' => false,
                'label' => 'avg. HR',
            ])
            ->add('qualitySession', CheckboxType::class, [
                'required' => false,
                'label' => 'Quality session',
            ])
            ->add('displayMode', ChoiceType::class, [
                'choices' => DataBrowserRowProfile::getChoices($this->translator),
                'choice_translation_domain' => false,
                'label' => 'Calendar view',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Type::class,
        ]);
    }
}
