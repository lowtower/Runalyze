<?php

namespace App\Form;

use App\Component\Activity\Value\EnergySource;
use App\Component\Activity\Weather\WeatherSource;
use App\Entity\Account;
use App\Entity\Route;
use App\Entity\Tag;
use App\Entity\Training;
use App\Form\Type\ActivityEquipmentType;
use App\Form\Type\ActivityRoundType;
use App\Form\Type\ActivityTypeChoiceType;
use App\Form\Type\CadenceType;
use App\Form\Type\DistanceType;
use App\Form\Type\DurationType;
use App\Form\Type\ElevationType;
use App\Form\Type\EnergyKcalType;
use App\Form\Type\HeartRateType;
use App\Form\Type\HumidityType;
use App\Form\Type\PowerType;
use App\Form\Type\PressureType;
use App\Form\Type\RpeType;
use App\Form\Type\SportChoiceType;
use App\Form\Type\TemperatureType;
use App\Form\Type\UnitPlaceholderType;
use App\Form\Type\WeatherConditionType;
use App\Form\Type\WindDirectionType;
use App\Form\Type\WindSpeedType;
use App\Repository\TagRepository;
use App\Services\Activity\DataSeriesRemover;
use League\Geotools\Exception\ExceptionInterface as GeohashException;
use League\Geotools\Geohash\Geohash;
use RuntimeException;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Markup;

/**
 * @extends AbstractType<Training>
 */
class ActivityType extends AbstractType
{
    public function __construct(
        protected TokenStorageInterface $TokenStorageInterface,
        protected TagRepository $TagRepository,
        private readonly TranslatorInterface $translator
    ) {}

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $attributions = [];

        foreach (WeatherSource::cases() as $source) {
            $attributions[$source->value] = new Markup(sprintf($this->translator->trans('Source of weather data: %s'), $source->getAttribution($this->translator)), 'UTF-8');
        }

        $view->vars['weather_source_attributions'] = $attributions;
    }

    /**
     * @throws RuntimeException if no account is associated with the current security token
     */
    protected function getAccount(): Account
    {
        $account = $this->TokenStorageInterface->getToken() instanceof TokenInterface ? $this->TokenStorageInterface->getToken()
            ->getUser() : null;

        if (! ($account instanceof Account)) {
            throw new RuntimeException('Activity type must have a valid account token.');
        }

        return $account;
    }

    /**
     * @return array<string, array<Tag|string>|bool|string>
     */
    protected function addTagChoiceOptions(): array
    {
        return [
            'class' => Tag::class,
            'choices' => $this->TagRepository->findAllFor($this->getAccount()),
            'choice_label' => 'tag',
            'label' => 'Assigned tags',
            'attr' => [
                'class' => 'full-size',
                'data-runalyze-multi-select' => 'create',
                'data-placeholder' => $this->translator->trans('Choose tag(s)'),
            ],
            'multiple' => true,
            'expanded' => false,
            'required' => false,
        ];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('temporaryHash', HiddenType::class, [
                'mapped' => false,
                'required' => false,
            ])
            ->add('time', DateTimeType::class, [
                'required' => true,
                'date_widget' => 'single_text',
                'time_widget' => 'single_text',
                'with_seconds' => true,
                'input' => 'timestamp',
                'model_timezone' => 'UTC',
                'view_timezone' => 'UTC',
            ])
            ->add('s', DurationType::class, [
                'required' => true,
                'label' => 'Duration',
            ])
            ->add('distance', DistanceType::class, [
                'required' => false,
            ])
            ->add('elevation', ElevationType::class, [
                'required' => false,
            ])
            ->add('pace', UnitPlaceholderType::class, [
                'required' => false,
                'mapped' => false,
                'empty_data' => null,
                'label' => 'Pace',
            ])
            ->add('sport', SportChoiceType::class, [
                'required' => false,
                'empty_data' => null,
                'placeholder' => null,
            ])
            ->add('type', ActivityTypeChoiceType::class, [
                'required' => false,
                'placeholder' => 'select type',
                'empty_data' => null,
            ])
            ->add('cadence', CadenceType::class, [
                // TODO: label depends on sport
                'required' => false,
            ])
            ->add('use_vo2max', CheckboxType::class, [
                'required' => false,
                'label' => 'VO2max for shape',
            ])
            ->add('is_public', CheckboxType::class, [
                'required' => false,
                'label' => 'Public',
            ])
            ->add('is_track', CheckboxType::class, [
                'required' => false,
                'label' => 'Track',
            ])
            ->add('title', TextType::class, [
                'required' => false,
            ])
            ->add('kcal', EnergyKcalType::class, [
                'label' => 'Energy',
                'required' => false,
            ])
            ->add('kcalSource', HiddenType::class)
            ->add('power', PowerType::class, [
                'label' => 'Power',
                'required' => false,
            ])
            ->add('pulseAvg', HeartRateType::class, [
                'label' => 'avg. HR',
                'required' => false,
            ])
            ->add('pulseMax', HeartRateType::class, [
                'label' => 'max. HR',
                'required' => false,
            ])
            ->add('rpe', RpeType::class, [
                'label' => 'RPE',
                'required' => false,
            ])
            ->add('temperature', TemperatureType::class, [
                'required' => false,
            ])
            ->add('wind_speed', WindSpeedType::class, [
                'label' => 'Wind speed',
                'required' => false,
            ])
            ->add('wind_deg', WindDirectionType::class, [
                'label' => 'Wind degrees',
                'required' => false,
            ])
            ->add('humidity', HumidityType::class, [
                'label' => 'Humidity',
                'required' => false,
            ])
            ->add('pressure', PressureType::class, [
                'label' => 'Pressure',
                'required' => false,
            ])
            ->add('weatherid', WeatherConditionType::class, [
                'required' => false,
                'label' => 'Weather',
                'placeholder' => null,
            ])
            ->add('weatherSource', HiddenType::class, [
                'required' => false,
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Notes',
                'required' => false,
                'attr' => [
                    'class' => 'fullwidth',
                ],
            ])
            ->add('routename', TextType::class, [
                'required' => false,
                'label' => 'Route',
            ])
            ->add('partner', TextType::class, [
                'required' => false,
            ])
            ->add('splits', CollectionType::class, [
                'entry_type' => ActivityRoundType::class,
                'mapped' => true,
                'prototype' => true,
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
            ])
            ->add('equipment', ActivityEquipmentType::class)
            ->add('activityId', HiddenType::class, [
                'required' => false,
            ])
            ->add('next-multi-editor', HiddenType::class, [
                'mapped' => false,
                'required' => false,
            ])
        ;
        $builder->get('kcalSource')
            ->addModelTransformer(new CallbackTransformer(
                static fn (?EnergySource $source): ?string => $source?->value,
                static fn (?string $source): ?EnergySource => EnergySource::tryFrom((string) $source)
            ));

        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event): void {
            /** @var Training $activity */
            $activity = $event->getData();

            $event->getForm()
                ->add('is_race', CheckboxType::class, [
                    'required' => false,
                    'label' => 'Race',
                    'mapped' => false,
                    'data' => $activity->hasRaceresult(),
                ]);

            $event->getForm()
                ->add('tag', EntityType::class, $this->addTagChoiceOptions());

            $this->setStartCoordinates($event->getForm(), $activity);

            if ($activity->getId()) {
                $this->addDataSeriesRemoverFields($event->getForm(), $activity);
            }
        });

        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event): void {
            $data = $event->getData();
            /** @var Training $activity */
            $activity = $event->getForm()
                ->getData();

            $submittedTagIds = $data['tag'] ?? [];
            $tagsToKeep = [];

            foreach ($submittedTagIds as $tag) {
                if (is_numeric($tag)) {
                    $tagElement = $this->TagRepository->findOneBy([
                        'id' => (int) $tag,
                        'account' => $this->getAccount(),
                    ]);
                } else {
                    $tagElement = new Tag()->setTag($tag)
                        ->setAccount($this->getAccount());
                    $this->TagRepository->save($tagElement);
                }

                if ($tagElement instanceof Tag) {
                    $tagsToKeep[] = $tagElement;
                }
            }

            foreach ($activity->getTag() as $currentTag) {
                if (! in_array($currentTag, $tagsToKeep, true)) {
                    $activity->removeTag($currentTag);
                }
            }

            foreach ($tagsToKeep as $tagToKeep) {
                if (! $activity->getTag()->contains($tagToKeep)) {
                    $activity->addTag($tagToKeep);
                }
            }

            $event->getForm()
                ->remove('tag');
            $event->getForm()
                ->add('tag', EntityType::class, array_merge($this->addTagChoiceOptions(), [
                    'mapped' => false,
                    'data' => $tagsToKeep,
                ]));

            unset($data['tag']);
            $event->setData($data);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Training::class,
        ]);
    }

    /**
     * @param FormInterface<*> $form
     */
    protected function setStartCoordinates(FormInterface $form, Training $activity): void
    {
        $data = '';

        $route = $activity->getRoute();

        if ($route instanceof Route && $route->hasGeohashes()) {
            if ($route->getStartpoint() === null) {
                $route->setStartEndGeohashes();
            }

            $startpoint = $route->getStartpoint();

            if ($startpoint !== null) {
                try {
                    /** @var Geohash $geohashObj */
                    $geohashObj = new Geohash()->decode($startpoint);
                    $coordinate = $geohashObj->getCoordinate();
                    $data = $coordinate->getLatitude() . ',' . $coordinate->getLongitude();
                } catch (GeohashException) {
                    // An invalid start point is treated like a missing one.
                }
            }
        }

        $form->add('start-coordinates', HiddenType::class, [
            'mapped' => false,
            'required' => false,
            'data' => $data,
        ]);
    }

    /**
     * @param FormInterface<*> $form
     */
    protected function addDataSeriesRemoverFields(FormInterface $form, Training $activity): void
    {
        $choices = DataSeriesRemover::getChoicesForActivity($activity);

        if ($choices !== []) {
            $form->add('data_series_remover', ChoiceType::class, [
                'label' => 'Remove data series',
                'choices' => $choices,
                'mapped' => false,
                'required' => false,
                'multiple' => true,
                'expanded' => true,
            ]);
        }
    }
}
