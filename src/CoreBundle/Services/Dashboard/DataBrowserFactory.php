<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Dashboard;

use DataBrowser;
use DataBrowserShared;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfigurationLoader;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetQuery;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DbalDatasetMetadata;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class DataBrowserFactory
{
    public function __construct(
        private Connection $connection,
        private DatasetConfigurationLoader $configurationLoader,
        private ConfigurationManager $configurationManager,
        private TranslatorInterface $translator,
        private string $databasePrefix
    ) {}

    /**
     * @param array<string, mixed> $query
     * @throws InvalidArgumentException if the account is not persisted
     */
    public function create(Account $account, array $query, ?string $athleteUrl = null, bool $showPrivateActivities = false): DataBrowser
    {
        $accountId = $account->getId();
        if ($accountId === null) {
            throw new InvalidArgumentException('Cannot create a data browser for an account without an ID.');
        }

        $configuration = $this->configurationManager->getList($account);
        $datasetConfiguration = $this->configurationLoader->load($accountId, isShared: $athleteUrl !== null);
        $datasetQuery = new DatasetQuery(
            $this->connection,
            $datasetConfiguration,
            $accountId,
            $this->translator,
            $this->databasePrefix,
            $configuration->useVO2maxCorrectionForElevation()
        );

        $metadata = new DbalDatasetMetadata($this->connection, $accountId, $this->databasePrefix);

        if ($athleteUrl !== null) {
            return new DataBrowserShared($accountId, $query, $showPrivateActivities, $athleteUrl, $this->translator, $datasetQuery, $configuration, $metadata);
        }

        return new DataBrowser($accountId, $query, translator: $this->translator, datasetQuery: $datasetQuery, configuration: $configuration, metadata: $metadata);
    }
}
