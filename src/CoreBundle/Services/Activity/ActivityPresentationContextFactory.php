<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Activity;

use DateTimeZone;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Runalyze\AgeGrade\Lookup;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationNotFoundException;
use Runalyze\Bundle\CoreBundle\Component\Activity\DbalActivityPresentationDataProvider;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Parameter\Application\Timezone;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class ActivityPresentationContextFactory
{
    public function __construct(
        private Connection $connection,
        private ConfigurationManager $configurationManager,
        private TranslatorInterface $translator,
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
        ?Lookup $ageGradeLookup = null,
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
            new DateTimeZone(Timezone::getFullNameByEnum($account->getTimezone())),
            $isShared,
            $ageGradeLookup,
            $ageGradeReferenceYear
        );
    }
}
