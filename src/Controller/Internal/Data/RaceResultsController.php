<?php

declare(strict_types=1);

namespace App\Controller\Internal\Data;

use App\Component\Account\AccountLocalDate;
use App\Component\Date\LocalTime;
use App\Entity\Account;
use App\Repository\PluginConfRepository;
use App\Repository\RaceresultRepository;
use App\Services\Activity\AgeGradeLookup;
use Runalyze\AgeGrade\AgeGrade;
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
            $dateTime = new LocalTime($race['time']);
            $distance = $race['officialDistance'];
            $ageGrade = $ageGradeLookup->getAgeGrade(
                $distance,
                $race['officialTime'],
                (int) $now->format('Y') - (int) $dateTime->format('Y'),
                $race['isTrack']
            );

            $result[] = [
                'name' => $race['name'],
                'date' => $dateTime->format('c'),
                'sport_id' => $race['sportId'],
                'distance' => $distance,
                'duration' => $race['officialTime'],
                'officially_measured' => $race['officiallyMeasured'],
                'place_total' => $race['placeTotal'],
                'place_gender' => $race['placeGender'],
                'place_ageclass' => $race['placeAgeclass'],
                'participants_total' => $race['participantsTotal'],
                'participants_gender' => $race['participantsGender'],
                'participants_ageclass' => $race['participantsAgeclass'],
                'vo2max' => $race['vo2max'],
                'vo2max_by_time' => $race['vo2maxByTime'],
                'vo2max_with_elevation' => $race['vo2maxWithElevation'],
                'age_grade' => $ageGrade?->getPerformance(),
                'age_grade_source' => $ageGrade instanceof AgeGrade ? $ageGradeLookup->getSourceLabel($distance, $race['isTrack']) : null,
                'is_fun' => in_array($race['activityId'], $funIds),
            ];
        }

        return new JsonResponse($result);
    }
}
