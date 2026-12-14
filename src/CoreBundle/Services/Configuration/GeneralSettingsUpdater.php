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
     * @return array{reload_flag: int, background: ?string, calendar_range: ?string}
     */
    public function apply(Account $account, ConfigTabGeneral $tab, array $settings): array
    {
        $changed = [];
        $flag = $tab->applyValidatedSettings($settings, static function (Handle $handle) use (&$changed): int {
            $changed[] = $handle->key();

            return $handle->reloadFlag();
        });

        $configuration = $this->configurationManager->getList($account);
        $result = [
            'reload_flag' => $flag,
            'background' => in_array('DESIGN_BG_FILE', $changed, true)
                ? 'assets/v2.x/img/backgrounds/' . basename((string) $configuration->get('design.DESIGN_BG_FILE'))
                : null,
            'calendar_range' => in_array('DB_DISPLAY_MODE', $changed, true)
                ? ($configuration->getDataBrowser()->showMonth() ? 'month' : 'week')
                : null,
        ];

        foreach ($changed as $key) {
            if ($key === 'DISTANCE_UNIT_SYSTEM') {
                Messages::adjustPacesInSportsConfiguration($this->translator);
            } elseif (in_array($key, [
                'ELEVATION_METHOD',
                'ELEVATION_TRESHOLD',
                'VO2MAX_USE_CORRECTION_FOR_ELEVATION',
                'VO2MAX_CORRECTION_POSITIVE_ELEVATION',
                'VO2MAX_CORRECTION_NEGATIVE_ELEVATION',
            ], true)) {
                Messages::useCleanup($this->translator);
            }
        }

        $recalculateVO2max = array_intersect($changed, ['VO2MAX_DAYS', 'VO2MAX_MANUAL_CORRECTOR']) !== [];
        $recalculateMarathon = $recalculateVO2max || array_intersect($changed, [
            'VO2MAX_MANUAL_VALUE',
            'BE_MIN_KM_FOR_LONGJOG',
            'BE_DAYS_FOR_LONGJOGS',
            'BE_DAYS_FOR_WEEK_KM',
            'BE_DAYS_FOR_WEEK_KM_MIN',
            'BE_PERCENTAGE_WEEK_KM',
        ]) !== [];
        $recalculateTrimp = array_intersect($changed, ['ATL_DAYS', 'CTL_DAYS']) !== [];

        if (! $recalculateMarathon && ! $recalculateTrimp) {
            return $result;
        }

        $oldVO2max = $configuration->getData()->getVO2maxShape();
        $oldMarathon = (int) $configuration->get('data.BASIC_ENDURANCE');

        $oldCtl = max(1, (int) $configuration->get('data.MAX_CTL'));
        $oldAtl = max(1, (int) $configuration->get('data.MAX_ATL'));

        if ($recalculateVO2max) {
            $this->recalculationManager->scheduleEffectiveVO2maxShapeCalculation($account);
        } elseif ($recalculateMarathon) {
            $this->recalculationManager->scheduleMarathonShapeCalculation($account);
        }

        if ($recalculateTrimp) {
            $this->recalculationManager->scheduleTrimpMaximaCalculation($account);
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

        if ($recalculateMarathon) {
            Messages::addValueRecalculated(
                $this->translator,
                $this->translator->trans('Marathon shape'),
                $configuration->get('data.BASIC_ENDURANCE') . ' &#37;',
                $oldMarathon . ' &#37;'
            );
        }

        if ($recalculateTrimp) {
            Messages::addValueRecalculated(
                $this->translator,
                $this->translator->trans('Maximal CTL'),
                (string) max(1, (int) $configuration->get('data.MAX_CTL')),
                (string) $oldCtl
            );
            Messages::addValueRecalculated(
                $this->translator,
                $this->translator->trans('Maximal ATL'),
                (string) max(1, (int) $configuration->get('data.MAX_ATL')),
                (string) $oldAtl
            );
        }

        return $result;
    }
}
