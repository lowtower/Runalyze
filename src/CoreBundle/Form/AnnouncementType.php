<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form;

use Runalyze\Bundle\CoreBundle\Component\Notifications\Message\AnnouncementMessage;
use Runalyze\Bundle\CoreBundle\Services\SupportedLocales;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Url;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * @extends AbstractType<array{text: string|null, link: string|null, language: string|null, lifetime: int|null}>
 */
final class AnnouncementType extends AbstractType
{
    private const int MAX_TEXT_LENGTH = 200;

    private const int MAX_LIFETIME = 365;

    public function __construct(
        private readonly SupportedLocales $supportedLocales
    ) {}

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('text', TextType::class, [
                'constraints' => [new NotBlank(), new Length(max: self::MAX_TEXT_LENGTH)],
                'attr' => [
                    'autocomplete' => 'off',
                    'maxlength' => self::MAX_TEXT_LENGTH,
                    'size' => 60,
                ],
            ])
            ->add('link', UrlType::class, [
                'required' => false,
                'default_protocol' => null,
                'constraints' => [new Url(protocols: ['http', 'https'], requireTld: false)],
                'attr' => [
                    'size' => 60,
                ],
            ])
            ->add('language', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'All languages',
                'choices' => $this->supportedLocales->getChoices(),
                'choice_translation_domain' => false,
            ])
            ->add('lifetime', IntegerType::class, [
                'constraints' => [new NotBlank(), new Range(min: 1, max: self::MAX_LIFETIME)],
                'attr' => [
                    'min' => 1,
                    'max' => self::MAX_LIFETIME,
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data' => [
                'text' => null,
                'link' => null,
                'language' => null,
                'lifetime' => 30,
            ],
            'constraints' => [new Callback(self::validateSize(...))],
        ]);
    }

    /**
     * @param array{text: string|null, link: string|null} $data
     */
    private static function validateSize(array $data, ExecutionContextInterface $context): void
    {
        if (! new AnnouncementMessage((string) $data['text'], (string) $data['link'])->isStorable()) {
            $context->buildViolation('The text and the link are too long together.')
                ->setTranslationDomain('messages')
                ->addViolation();
        }
    }
}
