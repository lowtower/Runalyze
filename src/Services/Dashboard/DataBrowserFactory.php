<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Component\Account\AccountLocalDate;
use App\Component\Dataset\DataBrowserView;
use App\Component\Dataset\DatasetConfigurationLoader;
use App\Component\Dataset\DatasetQuery;
use App\Component\Dataset\DbalDatasetMetadata;
use App\Entity\Account;
use App\Services\Configuration\ConfigurationManager;
use DateInvalidTimeZoneException;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class DataBrowserFactory
{
    public function __construct(
        private Connection $connection,
        private DatasetConfigurationLoader $configurationLoader,
        private ConfigurationManager $configurationManager,
        private TranslatorInterface $translator,
        #[Autowire(param: 'app.database_prefix')]
        private string $databasePrefix,
        private ClockInterface $clock
    ) {}

    /**
     * @param array<string, mixed> $query
     * @throws InvalidArgumentException if the account is not persisted
     */
    public function create(Account $account, array $query, ?string $athleteUrl = null, bool $showPrivateActivities = false): DataBrowserView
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

        return new DataBrowserView(
            $query,
            $this->translator,
            $datasetQuery,
            $metadata,
            $configuration->getDataBrowser(),
            $configuration->getGeneral()->getWeekStart(),
            $this->localNow($account),
            $configuration,
            $athleteUrl,
            $athleteUrl !== null,
            $showPrivateActivities
        );
    }

    private function localNow(Account $account): int
    {
        $now = $this->clock->now();

        try {
            return AccountLocalDate::localTimeFromInstant($account, $now)->getTimestamp();
        } catch (DateInvalidTimeZoneException) {
            return $now->getTimestamp();
        }
    }
}
