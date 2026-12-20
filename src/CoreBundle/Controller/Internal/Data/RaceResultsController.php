<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Controller\Internal\Data;

use Runalyze\Bundle\CoreBundle\Component\Account\AccountLocalDate;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\PluginConfRepository;
use Runalyze\Bundle\CoreBundle\Repository\RaceresultRepository;
use Runalyze\Bundle\CoreBundle\Services\Activity\AgeGradeLookup;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(path: '/_internal/data/race-results')]
class RaceResultsController extends AbstractController
{
    public function __construct(
        private readonly RaceresultRepository $raceresultRepository,
        private readonly PluginConfRepository $pluginConfRepository,
        private readonly AgeGradeLookup $ageGradeLookup,
        private readonly ClockInterface $clock
    ) {}

    #[Route(path: '/all', name: 'internal-data-race-results-all', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function allRaceResultsAction(#[CurrentUser] Account $account): JsonResponse
    {
        $result = [];
        $races = $this->raceresultRepository
            ->findAllWithActivityStats($account);
        $ageGradeLookup = $this->ageGradeLookup
            ->getLookup() ?: $this->ageGradeLookup
            ->getDefaultLookup();
        $funIds = $this->pluginConfRepository
            ->getAllActivityIdsOfFunRaces($account);

        $now = AccountLocalDate::localTimeFromInstant($account, $this->clock->now());
        foreach ($races as $race) {
            $ageGrade = $ageGradeLookup->getAgeGrade(
                $race->getOfficialDistance(),
                (int) $race->getOfficialTime(),
                (int) $race->getActivity()
                    ->getDateTime()
                    ->diff($now)
                    ->format('%y')
            );

            $result[] = [
                'name' => $race->getName(),
                'date' => $race->getActivity()
                    ->getDateTime()
                    ->format('c'),
                'sport_id' => $race->getActivity()
                    ->getSport()
                    ->getId(),
                'distance' => $race->getOfficialDistance(),
                'duration' => $race->getOfficialTime(),
                'officially_measured' => $race->getOfficiallyMeasured(),
                'place_total' => $race->getPlaceTotal(),
                'place_gender' => $race->getPlaceGender(),
                'place_ageclass' => $race->getPlaceAgeclass(),
                'participants_total' => $race->getParticipantsTotal(),
                'participants_gender' => $race->getParticipantsGender(),
                'participants_ageclass' => $race->getParticipantsAgeclass(),
                'vo2max' => $race->getActivity()
                    ->getVO2max(),
                'vo2max_by_time' => $race->getActivity()
                    ->getVO2maxByTime(),
                'vo2max_with_elevation' => $race->getActivity()
                    ->getVO2maxWithElevation(),
                'age_grade' => $ageGrade->getPerformance(),
                'is_fun' => in_array($race->getActivity()->getId(), $funIds),
            ];
        }

        return new JsonResponse($result);
    }
}
