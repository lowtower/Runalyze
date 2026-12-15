<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Dashboard;

use DateInvalidTimeZoneException;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Account\AccountLocalDate;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DataBrowserView;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfigurationLoader;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetQuery;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DbalDatasetMetadata;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class DataBrowserFactory
{
    public function __construct(
        private Connection $connection,
        private DatasetConfigurationLoader $configurationLoader,
        private ConfigurationManager $configurationManager,
        private TranslatorInterface $translator,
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
            $accountId,
            $query,
            $this->translator,
            $datasetQuery,
            $metadata,
            $configuration->getDataBrowser(),
            $configuration->getGeneral()->getWeekStart(),
            $configuration,
            $athleteUrl,
            $athleteUrl !== null,
            $showPrivateActivities,
            $athleteUrl !== null ? $this->localNow($account) : null
        );
    }

    private function localNow(Account $account): int
    {
        $now = $this->clock->now();

        try {
            return AccountLocalDate::localTimeFromInstant($account, $now)->getTimestamp();
        } catch (InvalidArgumentException | DateInvalidTimeZoneException) {
            return $now->getTimestamp();
        }
    }
}
