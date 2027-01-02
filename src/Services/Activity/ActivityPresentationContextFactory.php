<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Component\Activity\AccountActivityViewSettings;
use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\ActivityPresentationNotFoundException;
use App\Component\Activity\DbalActivityPresentationDataProvider;
use App\Component\Running\RunningAgeGradeLookup;
use App\Entity\Account;
use App\Services\Configuration\ConfigurationManager;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class ActivityPresentationContextFactory
{
    public function __construct(
        private Connection $connection,
        private ConfigurationManager $configurationManager,
        private TranslatorInterface $translator,
        #[Autowire(param: 'app.database_prefix')]
        private string $databasePrefix
    ) {}

    /**
     * @throws InvalidArgumentException if the account has no ID
     * @throws ActivityPresentationNotFoundException if the activity does not belong to the account
     */
    public function create(
        int $activityId,
        Account $account,
        bool $isShared = false,
        ?RunningAgeGradeLookup $ageGradeLookup = null,
        ?int $ageGradeReferenceYear = null
    ): ActivityPresentationContext {
        $accountId = $account->getId();

        if ($accountId === null) {
            throw new InvalidArgumentException('Cannot create an activity presentation for an account without an ID.');
        }

        $configuration = $this->configurationManager->getList($account);

        return new ActivityPresentationContext(
            $activityId,
            $accountId,
            $this->translator,
            new DbalActivityPresentationDataProvider($this->connection, $accountId, $this->databasePrefix, $this->translator, $configuration),
            new AccountActivityViewSettings($configuration),
            $account->getDateTimeZone(),
            $isShared,
            $ageGradeLookup,
            $ageGradeReferenceYear
        );
    }
}
