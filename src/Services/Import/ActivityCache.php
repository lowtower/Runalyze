<?php

declare(strict_types=1);

namespace App\Services\Import;

use App\Entity\Account;
use App\Entity\Training;
use InvalidArgumentException;
use Psr\Cache\CacheItemPoolInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class ActivityCache
{
    public function __construct(
        #[Autowire(service: 'app.cache.activity_uploads')]
        private readonly CacheItemPoolInterface $cache
    ) {}

    /**
     * @throws InvalidArgumentException if the activity does not belong to a persisted account
     * @throws RuntimeException if the activity cannot be cached
     */
    public function save(Training $activity): string
    {
        if (! $activity->hasAccount()) {
            throw new InvalidArgumentException('Cannot cache an activity without an account.');
        }

        $accountId = self::accountId($activity->getAccount());
        $hash = bin2hex(random_bytes(32));
        $item = $this->cache->getItem(self::cacheKey($accountId, $hash));
        $item->set($activity);

        if (! $this->cache->save($item)) {
            throw new RuntimeException('Cannot cache the imported activity.');
        }

        return $hash;
    }

    /**
     * Return the form activity for an empty token (manual entry), or null for an invalid or expired import.
     *
     * @throws InvalidArgumentException if the account is not persisted or the merge target belongs to a different account
     */
    public function get(Account $account, ?string $hash, ?Training $activityToMerge = null): ?Training
    {
        $accountId = self::accountId($account);

        if ($activityToMerge instanceof Training && ! self::belongsTo($activityToMerge, $accountId)) {
            throw new InvalidArgumentException('Cannot merge an activity for a different account.');
        }

        if ($hash === null || $hash === '') {
            return $activityToMerge;
        }

        $item = $this->cache->getItem(self::cacheKey($accountId, $hash));
        $activity = $item->isHit() ? $item->get() : null;

        if (! $activity instanceof Training || ! self::belongsTo($activity, $accountId)) {
            return null;
        }

        if ($activityToMerge instanceof Training) {
            return $this->merge($activity, $activityToMerge);
        }

        return $activity;
    }

    /**
     * @throws InvalidArgumentException if the account is not persisted
     */
    public function remove(Account $account, string $hash): void
    {
        $this->cache->deleteItem(self::cacheKey(self::accountId($account), $hash));
    }

    /**
     * @throws InvalidArgumentException if the account is not persisted
     */
    private static function accountId(Account $account): int
    {
        $id = $account->getId();
        if ($id === null) {
            throw new InvalidArgumentException('Cannot access the activity cache without a persisted account.');
        }

        return $id;
    }

    private static function cacheKey(int $accountId, string $hash): string
    {
        return hash('sha256', 'v2.activity_upload.' . $accountId . '.' . $hash);
    }

    private static function belongsTo(Training $activity, int $accountId): bool
    {
        return $activity->hasAccount() && $activity->getAccount()->getId() === $accountId;
    }

    private function merge(Training $activityFromCache, Training $activityToMerge): Training
    {
        $this->mergeActivityDataFromParserThatIsNotInForm($activityFromCache, $activityToMerge);

        $activityToMerge->setRoute($activityFromCache->getRoute());
        $activityToMerge->setTrackdata($activityFromCache->getTrackdata());
        $activityToMerge->setSwimdata($activityFromCache->getSwimdata());
        $activityToMerge->setHrv($activityFromCache->getHrv());
        $activityToMerge->setRaceresult($activityFromCache->getRaceresult());

        $activityToMerge->getAdapter()
            ->setAccountToRelatedEntities();

        return $activityToMerge;
    }

    protected function mergeActivityDataFromParserThatIsNotInForm(Training $activityFromCache, Training $activityToMerge): void
    {
        $activityToMerge->setTimezoneOffset($activityFromCache->getTimezoneOffset());
        $activityToMerge->setElapsedTime($activityFromCache->getElapsedTime());
        $activityToMerge->setFitVO2maxEstimate($activityFromCache->getFitVO2maxEstimate());
        $activityToMerge->setFitHrvAnalysis($activityFromCache->getFitHrvAnalysis());
        $activityToMerge->setFitRecoveryTime($activityFromCache->getFitRecoveryTime());
        $activityToMerge->setKcalInRest($activityFromCache->getKcalInRest()); // #TSC transfer calories in rest
        $activityToMerge->setFitTrainingEffectBenefit($activityFromCache->getFitTrainingEffectBenefit()); // #TSC transfer benefit
        $activityToMerge->setFitTrainingEffect($activityFromCache->getFitTrainingEffect());
        $activityToMerge->setFitAnaerobicTrainingEffect($activityFromCache->getFitAnaerobicTrainingEffect()); // #TSC: transfer anaerobic eff
        $activityToMerge->setFitPerformanceCondition($activityFromCache->getFitPerformanceCondition());
        $activityToMerge->setFitPerformanceConditionEnd($activityFromCache->getFitPerformanceConditionEnd());
        $activityToMerge->setFitLactateThresholdHR($activityFromCache->getFitLactateThresholdHR()); // #TSC: transfer LTHR
        $activityToMerge->setFitLactateThresholdPace($activityFromCache->getFitLactateThresholdPace()); // #TSC: transfer LTP
        $activityToMerge->setFitTotalAscent($activityFromCache->getFitTotalAscent()); // #TSC: transfer ascent
        $activityToMerge->setFitTotalDescent($activityFromCache->getFitTotalDescent()); // #TSC: transfer descent
        $activityToMerge->setFitSelfEvaluationFeeling($activityFromCache->getFitSelfEvaluationFeeling()); // #TSC: transfer...
        $activityToMerge->setFitSelfEvaluationPerceivedEffort($activityFromCache->getFitSelfEvaluationPerceivedEffort()); // #TSC: transfer...
        $activityToMerge->setFitLoadPeak($activityFromCache->getFitLoadPeak()); // #TSC: transfer...
        $activityToMerge->setFitRunTime($activityFromCache->getFitRunTime()); // #TSC: transfer...
        $activityToMerge->setFitWalkTime($activityFromCache->getFitWalkTime()); // #TSC: transfer...
        $activityToMerge->setFitStandTime($activityFromCache->getFitStandTime()); // #TSC: transfer...
        $activityToMerge->setFitSecondsInHrZones($activityFromCache->getFitSecondsInHrZones()); // #TSC: transfer...
        $activityToMerge->setFitSweatLoss($activityFromCache->getFitSweatLoss()); // #TSC: transfer...
        $activityToMerge->setAvgRespirationRate($activityFromCache->getAvgRespirationRate()); // #TSC: transfer...
        $activityToMerge->setMaxRespirationRate($activityFromCache->getMaxRespirationRate()); // #TSC: transfer...
        $activityToMerge->setPowerCalculated($activityFromCache->isPowerCalculated());
        $activityToMerge->setGroundcontact($activityFromCache->getGroundcontact());
        $activityToMerge->setGroundcontactBalance($activityFromCache->getGroundcontactBalance());
        $activityToMerge->setVerticalOscillation($activityFromCache->getVerticalOscillation());
        $activityToMerge->setAvgImpactGsLeft($activityFromCache->getAvgImpactGsLeft());
        $activityToMerge->setAvgImpactGsRight($activityFromCache->getAvgImpactGsRight());
        $activityToMerge->setAvgBrakingGsLeft($activityFromCache->getAvgBrakingGsLeft());
        $activityToMerge->setAvgBrakingGsRight($activityFromCache->getAvgBrakingGsRight());
        $activityToMerge->setAvgFootstrikeTypeLeft($activityFromCache->getAvgFootstrikeTypeLeft());
        $activityToMerge->setAvgFootstrikeTypeRight($activityFromCache->getAvgFootstrikeTypeRight());
        $activityToMerge->setAvgPronationExcursionLeft($activityFromCache->getAvgPronationExcursionLeft());
        $activityToMerge->setAvgPronationExcursionRight($activityFromCache->getAvgPronationExcursionRight());
        $activityToMerge->setCreator($activityFromCache->getCreator());
        $activityToMerge->setCreatorDetails($activityFromCache->getCreatorDetails());
        $activityToMerge->setFileName($activityFromCache->getFileName());
        $activityToMerge->setActivityId($activityFromCache->getActivityId());
        $activityToMerge->setPulseAvgActive($activityFromCache->getPulseAvgActive()); // #TSC: transfer hr
        $activityToMerge->setMaxHrUser($activityFromCache->getMaxHrUser()); // #TSC: transfer hr
        $activityToMerge->setHrZoneBounds($activityFromCache->getHrZoneBounds()); // #TSC: transfer hr
        $activityToMerge->setTotalCycles($activityFromCache->getTotalCycles()); // #TSC: transfer
        $activityToMerge->setSplitsAdditional($activityFromCache->getSplitsAdditional()); // #TSC: transfer
        $activityToMerge->setPaceGoal($activityFromCache->getPaceGoal()); // #TSC: transfer
        $activityToMerge->setWithGoal($activityFromCache->isWithGoal()); // #TSC: transfer

        if ($activityFromCache->isPowerCalculated() !== null) {
            $activityToMerge->setPower($activityFromCache->getPower());
        }
    }
}
