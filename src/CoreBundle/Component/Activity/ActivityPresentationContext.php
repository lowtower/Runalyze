<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use DateTimeZone;
use InvalidArgumentException;
use LogicException;
use Runalyze\AgeGrade\Lookup;
use Runalyze\Bundle\CoreBundle\Component\Configuration\ActivityPlotSettings;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityMapSettings;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;
use Runalyze\Model;
use Symfony\Contracts\Translation\TranslatorInterface;

class ActivityPresentationContext
{
    protected Model\Activity\Entity $Activity;

    protected Model\Trackdata\Entity $Trackdata;

    protected ?Model\Swimdata\Entity $Swimdata;

    protected ?Model\Route\Entity $Route;

    protected Model\HRV\Entity $HRV;

    protected SportDetails $Sport;

    protected ?RaceResultDetails $RaceResult;

    protected ActivityDataview $Dataview;

    /**
     * @throws InvalidArgumentException if the provider belongs to another account
     * @throws ActivityPresentationNotFoundException if the explicit provider cannot find the activity
     */
    public function __construct(
        int $activityID,
        protected readonly int $accountID,
        protected readonly TranslatorInterface $translator,
        protected readonly ActivityPresentationDataProvider $dataProvider,
        protected readonly ActivityPresentationSettings $settings,
        private readonly DateTimeZone $accountTimezone,
        protected readonly bool $isShared = false,
        protected readonly ?Lookup $ageGradeLookup = null,
        protected readonly ?int $ageGradeReferenceYear = null
    ) {
        if ($this->dataProvider->accountId() !== $accountID) {
            throw new InvalidArgumentException('The activity presentation provider belongs to another account.');
        }

        $this->Activity = $this->dataProvider->activity($activityID);
        $this->Trackdata = $this->dataProvider->trackdata($activityID);
        $this->Swimdata = $this->dataProvider->swimdata($activityID);
        $this->RaceResult = $this->dataProvider->raceResult($activityID);
        $routeId = (int) $this->Activity->get(Model\Activity\Entity::ROUTEID);
        $this->Route = $routeId !== 0 ? $this->dataProvider->route($routeId) : null;
        $this->HRV = $this->dataProvider->hrv($activityID);
        $this->Sport = $this->dataProvider->sport($this->Activity->sportid());

        $this->Swimdata->fillDistanceArray($this->Trackdata);
        $this->Swimdata->fillSwolfArray($this->Trackdata);

        $this->Dataview = $this->createDataview();
    }

    protected function createDataview(): ActivityDataview
    {
        return new ActivityDataview($this->Activity, $this->translator, $this->settings);
    }

    public function __clone(): void
    {
        $this->Activity = clone $this->Activity;
        $this->Trackdata = clone $this->Trackdata;
        $this->Swimdata = $this->Swimdata instanceof Model\Swimdata\Entity ? clone $this->Swimdata : null;
        $this->Route = $this->Route instanceof Model\Route\Entity ? clone $this->Route : null;
        $this->HRV = clone $this->HRV;
        $this->Dataview = $this->createDataview();
    }

    public function viewSettings(): ActivityViewSettings
    {
        return $this->settings;
    }

    public function configuration(): ?RunalyzeConfigurationList
    {
        return $this->settings->configuration();
    }

    public function activityPlotSettings(): ActivityPlotSettings
    {
        return $this->settings->plotSettings();
    }

    public function isAutomaticElevationCorrectionActivated(): bool
    {
        return $this->settings->isAutomaticElevationCorrectionActivated();
    }

    public function activityMapSettings(): ActivityMapSettings
    {
        return $this->settings->mapSettings();
    }

    public function accountId(): int
    {
        return $this->accountID;
    }

    public function accountTimezone(): DateTimeZone
    {
        return $this->accountTimezone;
    }

    public function ageGradeLookup(): ?Lookup
    {
        return $this->ageGradeLookup;
    }

    /**
     * The explicit reference year is the year used to construct the lookup.
     * Legacy callers may still supply a lookup based on the process-local current year.
     */
    public function ageGradeYearsAgo(): int
    {
        if ($this->ageGradeReferenceYear === null) {
            return (int) date('Y') - (int) date('Y', $this->Activity->timestamp());
        }

        return $this->ageGradeReferenceYear - (int) gmdate('Y', $this->Activity->timestamp());
    }

    public function activity(): Model\Activity\Entity
    {
        return $this->Activity;
    }

    public function trackdata(): Model\Trackdata\Entity
    {
        return $this->Trackdata;
    }

    /**
     * @throws LogicException
     */
    public function swimdata(): Model\Swimdata\Entity
    {
        return $this->Swimdata ?? throw new LogicException('The activity has no swim data.');
    }

    public function hrv(): Model\HRV\Entity
    {
        return $this->HRV;
    }

    public function sport(): SportDetails
    {
        return $this->Sport;
    }

    /**
     * @throws LogicException
     */
    public function route(): Model\Route\Entity
    {
        return $this->Route ?? throw new LogicException('The activity has no route.');
    }

    /**
     * @throws LogicException
     */
    public function raceResult(): RaceResultDetails
    {
        return $this->RaceResult ?? throw new LogicException('The activity has no race result.');
    }

    /**
     * @return list<EquipmentDetails>
     */
    public function equipment(): array
    {
        $id = $this->Activity->id();

        if ($id === null) {
            return [];
        }

        return $this->dataProvider->equipmentForActivity($id);
    }

    public function equipmentTypeName(int $typeId): string
    {
        return $this->dataProvider->equipmentTypeName($typeId);
    }

    /**
     * @return list<TagDetails>
     */
    public function tags(): array
    {
        $id = $this->Activity->id();

        if ($id === null) {
            return [];
        }

        return $this->dataProvider->tagForActivity($id);
    }

    public function titleByTypeOrSport(): string
    {
        $typeId = $this->Activity->typeid();

        if ($typeId === null || $typeId === 0) {
            return $this->sport()->name;
        }

        return $this->dataProvider->type($typeId)->name;
    }

    public function titleWithComment(): string
    {
        $label = $this->titleByTypeOrSport();
        $comment = $this->Activity->title();

        return $comment === '' ? $label : $label . ': ' . $comment;
    }

    public function dataview(): ActivityDataview
    {
        return $this->Dataview;
    }

    public function hasTrackdata(): bool
    {
        return ! $this->Trackdata->isEmpty();
    }

    public function hasRoute(): bool
    {
        return $this->Route instanceof Model\Route\Entity;
    }

    public function hasSwimdata(): bool
    {
        return $this->Swimdata instanceof Model\Swimdata\Entity;
    }

    public function hasHRV(): bool
    {
        return ! $this->HRV->isEmpty();
    }

    public function hasRaceResult(): bool
    {
        return $this->RaceResult instanceof RaceResultDetails;
    }

    public function isShared(): bool
    {
        return $this->isShared;
    }

    /**
     * The name often contains the places of the route, so it is hidden together with the map.
     */
    public function visibleRouteName(): string
    {
        return $this->Route instanceof Model\Route\Entity && ! $this->hideMap() ? $this->Route->name() : '';
    }

    public function hideMap(): bool
    {
        if (! $this->isShared()) {
            return false;
        }

        $RoutePrivacy = $this->settings->routePrivacy();

        if ($RoutePrivacy->showAlways()) {
            return false;
        }

        if ($RoutePrivacy->showRace()) {
            return ! $this->hasRaceResult();
        }

        return true;
    }
}
