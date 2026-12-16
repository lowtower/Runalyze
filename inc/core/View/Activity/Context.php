<?php

declare(strict_types=1);

namespace Runalyze\View\Activity;

use InvalidArgumentException;
use Runalyze\AgeGrade\Lookup;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationDataProvider;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationNotFoundException;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Compatibility adapter for legacy activity views.
 */
class Context extends ActivityPresentationContext
{
    /**
     * @throws InvalidArgumentException
     * @throws ActivityPresentationNotFoundException
     */
    public function __construct(
        int $activityID,
        int $accountID,
        bool $isShared = false,
        ?Lookup $ageGradeLookup = null,
        ?TranslatorInterface $translator = null,
        ?RunalyzeConfigurationList $configuration = null,
        ?ActivityPresentationDataProvider $dataProvider = null,
        ?int $ageGradeReferenceYear = null
    ) {
        $translator ??= TranslatorRegistry::translator();

        parent::__construct(
            $activityID,
            $accountID,
            $translator,
            $dataProvider ?? new LegacyActivityPresentationDataProvider($accountID, $translator),
            $configuration instanceof RunalyzeConfigurationList
                ? new AccountActivityViewSettings($configuration)
                : new LegacyActivityViewSettings($translator),
            $isShared,
            $ageGradeLookup,
            $ageGradeReferenceYear
        );
    }

    protected function createDataview(): Dataview
    {
        return new Dataview($this->Activity, $this->translator, $this->configuration());
    }

    public function dataview(): Dataview
    {
        assert($this->Dataview instanceof Dataview);

        return $this->Dataview;
    }
}
