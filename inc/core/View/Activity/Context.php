<?php

/**
 * This file contains class::Context
 * @package Runalyze\View\Activity
 */

namespace Runalyze\View\Activity;

use InvalidArgumentException;
use Runalyze\AgeGrade\Lookup;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationDataProvider;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationNotFoundException;
use Runalyze\Bundle\CoreBundle\Component\Configuration\ActivityPlotSettings;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityMapSettings;
use Runalyze\Configuration;
use Runalyze\Model;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\Util\LocalTime;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Activity context
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity
 */
class Context
{
    protected Model\Activity\Entity $Activity;

    protected Model\Trackdata\Entity $Trackdata;

    protected ?Model\Swimdata\Entity $Swimdata;

    protected ?Model\Route\Entity $Route;

    protected Model\HRV\Entity $HRV;

    protected Model\Sport\Entity $Sport;

    protected Model\RaceResult\Entity $RaceResult;

    protected \Runalyze\View\Activity\Dataview $Dataview;

    protected readonly TranslatorInterface $translator;

    /**
     * @throws InvalidArgumentException if the provider belongs to another account
     * @throws ActivityPresentationNotFoundException if the explicit provider cannot find the activity
     */
    public function __construct(
        int $activityID,
        protected readonly int $accountID,
        protected readonly bool $isShared = false,
        private readonly ?Lookup $ageGradeLookup = null,
        ?TranslatorInterface $translator = null,
        private readonly ?RunalyzeConfigurationList $configuration = null,
        private readonly ?ActivityPresentationDataProvider $dataProvider = null,
        private readonly ?int $ageGradeReferenceYear = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();

        if ($this->dataProvider instanceof ActivityPresentationDataProvider && $this->dataProvider->accountId() !== $accountID) {
            throw new InvalidArgumentException('The activity presentation provider belongs to another account.');
        }

        $Factory = $this->dataProvider ?? new Model\Factory($accountID, $this->translator);

        $this->Activity = $Factory->activity($activityID);
        $this->Trackdata = $Factory->trackdata($activityID);
        $this->Swimdata = $Factory->swimdata($activityID);
        $this->RaceResult = $Factory->raceResult($activityID);
        $this->Route = $this->Activity->get(Model\Activity\Entity::ROUTEID) ? $Factory->route($this->Activity->get(Model\Activity\Entity::ROUTEID)) : null;
        $this->HRV = $Factory->hrv($activityID);
        $this->Sport = $Factory->sport($this->Activity->sportid());

        $this->Swimdata->fillDistanceArray($this->Trackdata);
        $this->Swimdata->fillSwolfArray($this->Trackdata);

        $this->Dataview = new Dataview($this->Activity, $this->translator, $this->configuration);
    }

    public function __clone()
    {
        foreach (get_object_vars($this) as $property => $value) {
            if (! in_array($property, ['translator', 'ageGradeLookup', 'configuration', 'dataProvider'], true) && is_object($value)) {
                $this->{$property} = clone $value;
            }
        }
    }

    public function configuration(): ?RunalyzeConfigurationList
    {
        return $this->configuration;
    }

    public function activityPlotSettings(): ActivityPlotSettings
    {
        return $this->configuration?->getActivityView() ?? Configuration::ActivityView($this->translator);
    }

    public function activityMapSettings(): ActivityMapSettings
    {
        return $this->configuration instanceof RunalyzeConfigurationList
            ? ActivityMapSettings::fromConfiguration($this->configuration)
            : new LegacyActivityViewSettings($this->translator)->mapSettings();
    }

    public function accountId(): int
    {
        return $this->accountID;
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

        return $this->ageGradeReferenceYear - (int) LocalTime::date('Y', $this->Activity->timestamp());
    }

    public function activity(): Model\Activity\Entity
    {
        return $this->Activity;
    }

    public function trackdata(): Model\Trackdata\Entity
    {
        return $this->Trackdata;
    }

    public function swimdata(): Model\Swimdata\Entity
    {
        return $this->Swimdata;
    }

    public function hrv(): Model\HRV\Entity
    {
        return $this->HRV;
    }

    public function sport(): Model\Sport\Entity
    {
        return $this->Sport;
    }

    public function route(): Model\Route\Entity
    {
        return $this->Route;
    }

    public function raceResult(): Model\RaceResult\Entity
    {
        return $this->RaceResult;
    }

    /**
     * @return list<Model\Equipment\Entity>
     */
    public function equipment(): array
    {
        $id = $this->Activity->id();

        if ($id === null) {
            return [];
        }

        if ($this->dataProvider instanceof ActivityPresentationDataProvider) {
            return $this->dataProvider->equipmentForActivity($id);
        }

        /** @var list<Model\Equipment\Entity> $equipment */
        $equipment = new Model\Factory($this->accountId(), $this->translator)->equipmentForActivity($id);

        return $equipment;
    }

    public function equipmentType(int $typeId): Model\EquipmentType\Entity
    {
        $provider = $this->dataProvider ?? new Model\Factory($this->accountId(), $this->translator);

        return $provider->equipmentType($typeId);
    }

    /**
     * @return list<Model\Tag\Entity>
     */
    public function tags(): array
    {
        $id = $this->Activity->id();

        if ($id === null) {
            return [];
        }

        if ($this->dataProvider instanceof ActivityPresentationDataProvider) {
            return $this->dataProvider->tagForActivity($id);
        }

        /** @var list<Model\Tag\Entity> $tags */
        $tags = new Model\Factory($this->accountId(), $this->translator)->tagForActivity($id);

        return $tags;
    }

    public function titleByTypeOrSport(): string
    {
        $typeId = $this->Activity->typeid();

        if ($typeId === null || $typeId === 0) {
            return $this->sport()->name();
        }

        $provider = $this->dataProvider ?? new Model\Factory($this->accountId(), $this->translator);

        return $provider->type($typeId)->name();
    }

    public function titleWithComment(): string
    {
        $label = $this->titleByTypeOrSport();
        $comment = $this->Activity->title();

        return $comment === '' ? $label : $label . ': ' . $comment;
    }

    public function dataview(): \Runalyze\View\Activity\Dataview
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
        return ! $this->RaceResult->isEmpty();
    }

    public function isShared(): bool
    {
        return $this->isShared;
    }

    public function hideMap(): bool
    {
        if (! $this->isShared()) {
            return false;
        }

        $RoutePrivacy = $this->configuration?->getPrivacy()->getRoutePrivacy() ?? Configuration::Privacy($this->translator)->RoutePrivacy();

        if ($RoutePrivacy->showAlways()) {
            return false;
        }

        if ($RoutePrivacy->showRace()) {
            return ! $this->hasRaceResult();
        }

        return true;
    }
}
