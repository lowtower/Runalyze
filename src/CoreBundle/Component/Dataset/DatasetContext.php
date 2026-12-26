<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

use InvalidArgumentException;
use LogicException;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityDataview;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinker;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityTypeDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Sport\SportDetails;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Symfony\Contracts\Translation\TranslatorInterface;

class DatasetContext
{
    protected ActivityDetails $Activity;

    /**
     * @var array<string, mixed>
     */
    protected array $ActivityData = [];

    protected ?SportDetails $Sport = null;

    protected ?ActivityTypeDetails $Type = null;

    protected ActivityDataview $Dataview;

    protected ActivityLinker $Linker;

    protected bool $IsRunning = false;

    private readonly ActivityViewSettings $viewSettings;

    private readonly bool $routeNamesAreVisible;

    /**
     * @param array<string, mixed>|ActivityDetails $dataOrObject
     * @throws InvalidArgumentException
     */
    public function __construct(
        array|ActivityDetails $dataOrObject,
        private readonly TranslatorInterface $translator,
        private readonly DatasetMetadataProvider $metadata,
        private readonly ?SportDetails $summarySport = null,
        private readonly ?SharedActivityUrlGenerator $sharedActivityUrls = null,
        private readonly bool $isShared = false,
        ?RunalyzeConfigurationList $configuration = null,
        ?ActivityViewSettings $settings = null
    ) {
        $this->routeNamesAreVisible = ! $this->isShared || ($configuration?->getPrivacy()->getRoutePrivacy()->showAlways() ?? true);
        $this->viewSettings = $settings ?? new AccountActivityViewSettings($configuration ?? new RunalyzeConfigurationList($this->translator));

        if (is_array($dataOrObject)) {
            $this->setActivityData($dataOrObject);
        } else {
            $this->setActivity($dataOrObject);
        }
    }

    public function setActivity(ActivityDetails $object): void
    {
        $this->Activity = $object;
        $this->Dataview = new ActivityDataview($object, $this->translator, $this->viewSettings);

        $this->Linker = new ActivityLinker($object, $this->viewSettings->weekStart());

        $this->Sport = $this->summarySport ?? ($object->sportid() > 0 ? $this->metadata()->sport($object->sportid()) : null);
        $this->Type = $object->typeid() > 0 ? $this->metadata()->type($object->typeid()) : null;
        $this->ActivityData = $object->completeData();
        $this->IsRunning = $this->Sport?->internalSport === InternalSport::Running;
    }

    /**
     * @param array<string, mixed> $data
     * @throws InvalidArgumentException
     */
    public function setActivityData(array $data): void
    {
        if ($data === []) {
            throw new InvalidArgumentException('Provided data must not be empty.');
        }

        $this->setActivity(new ActivityDetails($data, $this->translator, $this->viewSettings->temperatureUnit(), $this->viewSettings->distanceUnitSystem()));
        $this->ActivityData = $data;
    }

    public function metadata(): DatasetMetadataProvider
    {
        return $this->metadata;
    }

    public function activity(): ActivityDetails
    {
        return $this->Activity;
    }

    public function weather(): Weather
    {
        return $this->Dataview->weather();
    }

    public function dataview(): ActivityDataview
    {
        return $this->Dataview;
    }

    public function linker(): ActivityLinker
    {
        return $this->Linker;
    }

    public function publicActivityUrl(): ?string
    {
        $id = $this->Activity->id();

        return $id > 0 && $this->Activity->isPublic() ? $this->sharedActivityUrls?->generate($id) : null;
    }

    public function isShared(): bool
    {
        return $this->isShared;
    }

    public function areRouteNamesVisible(): bool
    {
        return $this->routeNamesAreVisible;
    }

    public function hasSport(): bool
    {
        return $this->Sport instanceof SportDetails;
    }

    /**
     * @throws LogicException
     */
    public function sport(): SportDetails
    {
        if (! $this->Sport instanceof SportDetails) {
            throw new LogicException('No sport is available in the dataset context.');
        }

        return $this->Sport;
    }

    public function isRunning(): bool
    {
        return $this->IsRunning;
    }

    public function hasType(): bool
    {
        return $this->Type instanceof ActivityTypeDetails;
    }

    /**
     * @throws LogicException
     */
    public function type(): ActivityTypeDetails
    {
        if (! $this->Type instanceof ActivityTypeDetails) {
            throw new LogicException('No activity type is available in the dataset context.');
        }

        return $this->Type;
    }

    public function hasData(string $key): bool
    {
        return isset($this->ActivityData[$key]);
    }

    /**
     * Get additional data that is not in the activity object.
     *
     * @throws InvalidArgumentException
     */
    public function data(string $key, bool $returnNullForUnknownKeys = false): mixed
    {
        if (! isset($this->ActivityData[$key])) {
            if ($returnNullForUnknownKeys) {
                return null;
            }

            throw new InvalidArgumentException('Provided key "' . $key . '" does not exist in activity data.');
        }

        return $this->ActivityData[$key];
    }

    public function setData(string $key, mixed $value): void
    {
        $this->ActivityData[$key] = $value;
    }
}
