<?php

declare(strict_types=1);

namespace App\Form;

use App\Component\Legal\LegalDocument;
use App\Entity\Account;
use App\Services\LegalDocumentStore;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Component\Validator\Constraints\IdenticalTo;
use Symfony\Component\Validator\Constraints\IsTrue;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @extends AbstractType<Account>
 */
class RegistrationType extends AbstractType
{
    public function __construct(
        private readonly LegalDocumentStore $legalDocuments,
        private readonly LocaleSwitcher $localeSwitcher
    ) {}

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
            ->add('textTimezone', HiddenType::class, [
                'mapped' => false,
                'required' => false,
            ])
        ;

        $terms = $this->legalDocuments->resolve(LegalDocument::Terms, $this->localeSwitcher->getLocale());
        if ($terms['content'] !== '') {
            $revision = hash('sha256', $terms['language'] . "\0" . $terms['format'] . "\0" . $terms['content']);
            $builder
                ->add('termsAccepted', CheckboxType::class, [
                    'mapped' => false,
                    'constraints' => new IsTrue(message: 'You have to accept our terms of use'),
                    'label' => 'Accept our terms of use',
                ])
                ->add('termsRevision', HiddenType::class, [
                    'mapped' => false,
                    'data' => $revision,
                    'error_bubbling' => false,
                    'constraints' => [
                        new NotBlank(message: 'The terms of use have changed. Reload the page to review them.'),
                        new IdenticalTo(value: $revision, message: 'The terms of use have changed. Reload the page to review them.'),
                    ],
                ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Account::class,
        ]);
    }
}
