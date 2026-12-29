<?php

declare(strict_types=1);

namespace App\Form\Tools;

use App\Entity\Account;
use App\Entity\Sport;
use App\Repository\SportRepository;
use App\Repository\TrainingRepository;
use RuntimeException;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * @extends AbstractType<array{postertype: list<string>, year: int|string, title: string, sport: Sport, size: int, backgroundColor: string, trackColor: string, textColor: string, raceColor: string}>
 */
class PosterType extends AbstractType
{
    public function __construct(
        protected SportRepository $SportRepository,
        protected TrainingRepository $TrainingRepository,
        protected TokenStorageInterface $TokenStorageInterface
    ) {}

    /**
     * @throws RuntimeException
     */
    protected function getAccount(): Account
    {
        $account = $this->TokenStorageInterface->getToken()?->getUser();

        if (! $account instanceof Account) {
            throw new RuntimeException('Poster type must have a valid account token.');
        }

        return $account;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $account = $this->getAccount();
        $colorConstraints = [new NotBlank(), new Regex('/^#[0-9a-f]{6}$/iD')];

        $builder
            ->add('postertype', ChoiceType::class, [
                'constraints' => [new NotBlank()],
                'data' => ['heatmap'],
                'multiple' => true,
                'choices' => [
                    'Circular' => 'circular',
                    'Calendar' => 'calendar',
                    'Grid' => 'grid',
                    'Heatmap' => 'heatmap',
                ],
                'attr' => [
                    'class' => 'full-size',
                    'data-runalyze-multi-select' => '',
                ],
            ])
            ->add('year', ChoiceType::class, [
                'constraints' => [new NotBlank()],
                'data' => $options['default_year'],
                'choices' => $this->TrainingRepository->getActiveYearsFor($account, null, 2),
                'choice_translation_domain' => false,
                'choice_label' => static fn (int|string $year): string => (string) $year,
            ])
            ->add('title', TextType::class, [
                'constraints' => [new NotBlank(), new Length(max: 11)],
                'data' => ' ',
                'attr' => [
                    'maxlength' => 11,
                ],
            ])
            ->add('sport', ChoiceType::class, [
                'constraints' => [new NotBlank()],
                'choices' => $this->SportRepository->findWithDistancesFor($account),
                'choice_translation_domain' => false,
                'choice_label' => static fn (Sport $sport): string => $sport->getName(),
                'choice_value' => 'getId',
            ])
            ->add('size', ChoiceType::class, [
                'constraints' => [new NotBlank()],
                'choices' => [
                    'DIN A4' => 4000,
                    'DIN A3' => 5000,
                    'DIN A2' => 7000,
                    'DIN A1' => 10000,
                    'DIN A0' => 14000,
                ],
            ])
            ->add('backgroundColor', ColorType::class, [
                'constraints' => $colorConstraints,
                'data' => '#222222',
                'label' => 'Background',
            ])
            ->add('trackColor', ColorType::class, [
                'constraints' => $colorConstraints,
                'data' => '#4DD2FF',
                'label' => 'Activity',
            ])
            ->add('textColor', ColorType::class, [
                'constraints' => $colorConstraints,
                'data' => '#FFFFFF',
                'label' => 'Text',
            ])
            ->add('raceColor', ColorType::class, [
                'constraints' => $colorConstraints,
                'data' => '#FFFF00',
                'label' => 'Race',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('default_year');
        $resolver->setAllowedTypes('default_year', 'int');
    }
}
