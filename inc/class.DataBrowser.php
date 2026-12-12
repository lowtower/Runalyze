<?php

declare(strict_types=1);

use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\DataBrowser as BrowserConfiguration;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DataBrowserView;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetMetadataProvider;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetQuery;
use Runalyze\Configuration;
use Runalyze\Dataset\Configuration as LegacyDatasetConfiguration;
use Runalyze\Dataset\LegacyDatasetMetadata;
use Runalyze\Dataset\Query as LegacyDatasetQuery;
use Runalyze\Model\Factory;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Compatibility adapter for legacy data browser callers.
 */
class DataBrowser extends DataBrowserView
{
    #[\Override]
    protected bool $isShared = false;

    protected ?Factory $Factory = null;

    private readonly TranslatorInterface $legacyTranslator;

    /**
     * @param array<string, mixed> $query
     */
    public function __construct(
        int $accountId,
        array $query,
        ?string $athleteUrl = null,
        ?TranslatorInterface $translator = null,
        ?DatasetQuery $datasetQuery = null,
        ?RunalyzeConfigurationList $configuration = null,
        ?DatasetMetadataProvider $metadata = null,
        bool $showPrivateActivities = false
    ) {
        $this->legacyTranslator = $translator ?? TranslatorRegistry::translator();
        $queryData = $datasetQuery;

        if (! $queryData instanceof DatasetQuery) {
            $db = DB::getInstance();
            $datasetConfiguration = new LegacyDatasetConfiguration($db, $accountId, isShared: $this->isShared, translator: $this->legacyTranslator);
            $queryData = new LegacyDatasetQuery($datasetConfiguration, $db, $accountId, $this->legacyTranslator);
        }

        if ($configuration instanceof RunalyzeConfigurationList) {
            $browserConfiguration = $configuration->getDataBrowser();
            $weekStart = $configuration->getGeneral()->getWeekStart();
        } else {
            $legacy = Configuration::DataBrowser($this->legacyTranslator);
            $browserConfiguration = new BrowserConfiguration($this->legacyTranslator, [
                'DB_DISPLAY_MODE' => $legacy->mode()->valueAsString(),
                'DB_SHOW_DATASET_LABELS' => $legacy->showLabels() ? 'true' : 'false',
                'DB_SHOW_CREATELINK_FOR_DAYS' => $legacy->showCreateLink() ? 'true' : 'false',
                'DB_SHOW_ACTIVE_DAYS_ONLY' => $legacy->showActiveDaysOnly() ? 'true' : 'false',
                'DB_REVERSE_MODE' => $legacy->reverseMode() ? 'true' : 'false',
            ]);
            $weekStart = Configuration::General($this->legacyTranslator)->weekStart();
        }

        parent::__construct(
            $accountId,
            $query,
            $this->legacyTranslator,
            $queryData,
            $metadata ?? new LegacyDatasetMetadata($accountId, $this->legacyTranslator),
            $browserConfiguration,
            $weekStart,
            $configuration,
            $athleteUrl,
            $this->isShared,
            $showPrivateActivities
        );
    }

    public function getFactory(): Factory
    {
        return $this->Factory ??= new Factory($this->accountId, $this->legacyTranslator);
    }
}
