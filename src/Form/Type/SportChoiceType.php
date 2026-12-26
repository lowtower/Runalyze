<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\Sport;
use App\Entity\Type;
use App\Form\AbstractTokenStorageAwareType;
use App\Form\ConfigurationManagerAwareTrait;
use App\Repository\SportRepository;
use App\Services\Configuration\ConfigurationManager;
use Closure;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * @extends AbstractTokenStorageAwareType<Sport|null>
 */
class SportChoiceType extends AbstractTokenStorageAwareType
{
    use ConfigurationManagerAwareTrait;

    public function __construct(
        TokenStorageInterface $tokenStorage,
        protected SportRepository $SportRepository,
        ConfigurationManager $configurationManager
    ) {
        parent::__construct($tokenStorage);
        $this->ConfigurationManager = $configurationManager;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'choices' => fn (Options $options): Collection => $this->getConfigurationList()
                ->getActivityForm()
                ->getDatabaseOrderForSport()
                ->sortCollection(
                    $this->getAccount()
                        ->getSports()
                ),
            'choice_label' => fn (Sport $sport, $key, $index): string => $sport->getName(),
            'choice_value' => fn (?Sport $sport = null): int|string|null => $sport instanceof Sport ? $sport->getId() : '',
            'choice_attr' => function (Options $options): Closure {
                $sportIds = array_filter(
                    $this->getAccount()
                        ->getSports()
                        ->map(static fn (Sport $sport): ?int => $sport->getId())
                        ->toArray(),
                    static fn (?int $id): bool => $id !== null
                );
                $sportToEquipmentCategoryRelations = $this->SportRepository->findEquipmentCategoryIdsFor($sportIds);

                return function (Sport $sport, $key, $index) use ($sportToEquipmentCategoryRelations): array {
                    $sportId = $sport->getId();
                    $availableEquipmentTypes = [];

                    foreach ($sportToEquipmentCategoryRelations as $relation) {
                        if ($sportId == $relation['sport_id']) {
                            $availableEquipmentTypes[] = $relation['equipment_type_id'];
                        }
                    }

                    return [
                        'data-outside' => $sport->getOutside() ? '1' : '0',
                        'data-energy' => $sport->getKcal(),
                        'data-internal' => $sport->getInternalSportId() ?: '',
                        'data-distances' => $sport->getDistances() ? '1' : '0',
                        'data-speed' => $sport->getSpeed(),
                        'data-activity-type' => $sport->getDefaultType() instanceof Type ? $sport->getDefaultType()
                            ->getId() : '',
                        'data-equipment-types' => json_encode($availableEquipmentTypes),
                        'data-privacy' => $sport->getDefaultPrivacy() ? '1' : '0',
                        'data-power' => $sport->getPower() ? '1' : '0',
                    ];
                };
            },
            'choice_translation_domain' => false,
        ]);
    }

    public function getParent(): string
    {
        return ChoiceType::class;
    }
}
