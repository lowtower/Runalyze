<?php

declare(strict_types=1);

use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetMetadataProvider;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetQuery;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Compatibility adapter for legacy shared data browser callers.
 */
class DataBrowserShared extends DataBrowser
{
    #[\Override]
    protected bool $isShared = true;

    protected bool $ShowEditLink = false;

    /**
     * @param array<string, mixed> $query
     */
    public function __construct(
        int $accountId,
        array $query,
        bool $showPrivateActivities,
        string $athleteUrl,
        ?TranslatorInterface $translator = null,
        ?DatasetQuery $datasetQuery = null,
        ?RunalyzeConfigurationList $configuration = null,
        ?DatasetMetadataProvider $metadata = null
    ) {
        parent::__construct($accountId, $query, $athleteUrl, $translator, $datasetQuery, $configuration, $metadata, $showPrivateActivities);
    }
}
