<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Configuration;

use ConfigTabGeneral;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\RecalculationManager;
use Runalyze\Configuration\Handle;
use Runalyze\Configuration\Messages;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class GeneralSettingsUpdater
{
    public function __construct(
        private ConfigurationManager $configurationManager,
        private RecalculationManager $recalculationManager,
        private TranslatorInterface $translator
    ) {}

    /**
     * @param array<string, bool|int|float|string|null> $settings
     */
    public function apply(Account $account, ConfigTabGeneral $tab, array $settings): int
    {
        $recalculateVO2max = false;
        $recalculateMarathon = false;
        $flag = $tab->applyValidatedSettings($settings, static function (Handle $handle) use (&$recalculateVO2max, &$recalculateMarathon): int {
            if (in_array($handle->key(), ['VO2MAX_DAYS', 'VO2MAX_MANUAL_CORRECTOR'], true)) {
                $recalculateVO2max = true;
                $recalculateMarathon = true;

                return $handle->reloadFlag();
            }

            if (in_array($handle->key(), [
                'VO2MAX_MANUAL_VALUE',
                'BE_MIN_KM_FOR_LONGJOG',
                'BE_DAYS_FOR_LONGJOGS',
                'BE_DAYS_FOR_WEEK_KM',
                'BE_DAYS_FOR_WEEK_KM_MIN',
                'BE_PERCENTAGE_WEEK_KM',
            ], true)) {
                $recalculateMarathon = true;

                return $handle->reloadFlag();
            }

            return $handle->processOnchangeEvents();
        });

        if (! $recalculateMarathon) {
            return $flag;
        }

        $configuration = $this->configurationManager->getList($account);
        $oldVO2max = $configuration->getData()->getVO2maxShape();
        $oldMarathon = (int) $configuration->get('data.BASIC_ENDURANCE');

        if ($recalculateVO2max) {
            $this->recalculationManager->scheduleEffectiveVO2maxShapeCalculation($account);
        } else {
            $this->recalculationManager->scheduleMarathonShapeCalculation($account);
        }

        $this->recalculationManager->runScheduledTasks();

        $configuration = $this->configurationManager->getList($account);
        if ($recalculateVO2max) {
            Messages::addValueRecalculated(
                $this->translator,
                $this->translator->trans('VO<sub>2</sub>max shape'),
                number_format($configuration->getData()->getVO2maxShape(), 1),
                number_format($oldVO2max, 1)
            );
        }

        Messages::addValueRecalculated(
            $this->translator,
            $this->translator->trans('Marathon shape'),
            $configuration->get('data.BASIC_ENDURANCE') . ' &#37;',
            $oldMarathon . ' &#37;'
        );

        return $flag;
    }
}
