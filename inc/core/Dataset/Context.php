<?php

declare(strict_types=1);

namespace Runalyze\Dataset;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetMetadataProvider;
use Runalyze\Bundle\CoreBundle\Services\Activity\SharedActivityUrlGenerator;
use Runalyze\Model\Activity\Entity as ActivityEntity;
use Runalyze\Model\Factory;
use Runalyze\Model\Sport\Entity as SportEntity;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity\LegacyActivityViewSettings;
use Symfony\Contracts\Translation\TranslatorInterface;

class Context extends DatasetContext
{
    private readonly LegacyDatasetMetadata $legacyMetadata;

    /**
     * @param array<string, mixed>|ActivityEntity $dataOrObject
     * @throws InvalidArgumentException
     */
    public function __construct(
        mixed $dataOrObject,
        int $accountID,
        ?SportEntity $summarySport = null,
        ?SharedActivityUrlGenerator $sharedActivityUrls = null,
        bool $isShared = false,
        ?TranslatorInterface $translator = null,
        ?DatasetMetadataProvider $metadata = null,
        ?RunalyzeConfigurationList $configuration = null
    ) {
        if (! is_array($dataOrObject) && ! $dataOrObject instanceof ActivityEntity) {
            throw new InvalidArgumentException('Provided data must be an array or activity object.');
        }

        $translator ??= TranslatorRegistry::translator();
        $this->legacyMetadata = new LegacyDatasetMetadata($accountID, $translator, $configuration);

        parent::__construct(
            $dataOrObject,
            $translator,
            $metadata ?? $this->legacyMetadata,
            $summarySport,
            $sharedActivityUrls,
            $isShared,
            $configuration,
            $configuration instanceof RunalyzeConfigurationList ? null : new LegacyActivityViewSettings($translator)
        );
    }

    public function factory(): Factory
    {
        return $this->legacyMetadata->factory();
    }
}
