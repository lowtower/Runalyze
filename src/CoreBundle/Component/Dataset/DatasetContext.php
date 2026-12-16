<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

use InvalidArgumentException;
use LogicException;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityDataview;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinker;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Data\Weather;
use Runalyze\Model\Activity\Entity as ActivityEntity;
use Runalyze\Model\Sport\Entity as SportEntity;
use Runalyze\Model\Type\Entity as TypeEntity;
use Runalyze\Profile\Sport\SportProfile;
use Runalyze\View\Activity\LegacyActivityViewSettings;
use Runalyze\View\Activity\Linker as LegacyLinker;
use Symfony\Contracts\Translation\TranslatorInterface;

class DatasetContext
{
    protected ActivityEntity $Activity;

    /**
     * @var array<string, mixed>
     */
    protected array $ActivityData = [];

    protected ?SportEntity $Sport = null;

    protected ?TypeEntity $Type = null;

    protected ActivityDataview $Dataview;

    protected ActivityLinker $Linker;

    protected bool $IsRunning = false;

    private readonly ActivityViewSettings $viewSettings;

    /**
     * @param array<string, mixed>|ActivityEntity $dataOrObject
     * @throws InvalidArgumentException
     */
    public function __construct(
        array|ActivityEntity $dataOrObject,
        private readonly TranslatorInterface $translator,
        private readonly DatasetMetadataProvider $metadata,
        private readonly ?SportEntity $summarySport = null,
        private readonly ?SharedActivityUrlGenerator $sharedActivityUrls = null,
        private readonly bool $isShared = false,
        private readonly ?RunalyzeConfigurationList $configuration = null
    ) {
        $this->viewSettings = $this->configuration instanceof RunalyzeConfigurationList
            ? new AccountActivityViewSettings($this->configuration)
            : new LegacyActivityViewSettings($this->translator);

        if (is_array($dataOrObject)) {
            $this->setActivityData($dataOrObject);
        } else {
            $this->setActivity($dataOrObject);
        }
    }

    public function setActivity(ActivityEntity $object): void
    {
        $this->Activity = $object;
        $this->Dataview = new ActivityDataview($object, $this->translator, $this->viewSettings);

        if ($this->configuration instanceof RunalyzeConfigurationList) {
            $this->Linker = new ActivityLinker($object, $this->translator, $this->configuration->getGeneral()->getWeekStart());
        } else {
            $this->Linker = new LegacyLinker($object, $this->translator);
        }

        $this->Sport = $this->summarySport ?? ($object->sportid() > 0 ? $this->metadata()->sport($object->sportid()) : null);
        $this->Type = $object->typeid() > 0 ? $this->metadata()->type($object->typeid()) : null;
        $this->ActivityData = $object->completeData();
        $this->IsRunning = $this->Sport?->getInternalProfileEnum() === SportProfile::RUNNING;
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

        $general = $this->configuration?->getGeneral();
        $this->setActivity(new ActivityEntity($data, $this->translator, $general?->getTemperatureUnit(), $general?->getDistanceUnitSystem()));
        $this->ActivityData = $data;
    }

    public function metadata(): DatasetMetadataProvider
    {
        return $this->metadata;
    }

    public function activity(): ActivityEntity
    {
        return $this->Activity;
    }

    public function weather(): ?Weather
    {
        return $this->configuration instanceof RunalyzeConfigurationList
            ? $this->Dataview->weather()
            : $this->Activity->weather();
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

    public function hasSport(): bool
    {
        return $this->Sport instanceof SportEntity;
    }

    /**
     * @throws LogicException
     */
    public function sport(): SportEntity
    {
        if (! $this->Sport instanceof SportEntity) {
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
        return $this->Type instanceof TypeEntity;
    }

    /**
     * @throws LogicException
     */
    public function type(): TypeEntity
    {
        if (! $this->Type instanceof TypeEntity) {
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
