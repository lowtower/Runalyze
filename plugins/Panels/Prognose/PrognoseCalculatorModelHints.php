<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Prognose;

use Runalyze\Bundle\CoreBundle\Model\Prognosis\Bock;
use Runalyze\Bundle\CoreBundle\Model\Prognosis\PrognosisInterface;
use Runalyze\Bundle\CoreBundle\Model\Prognosis\VO2max;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class PrognoseCalculatorModelHints
{
    public function __construct(
        private TranslatorInterface $translator
    ) {}

    /**
     * @return list<array{type: 'info'|'warning', text: string}>
     */
    public function forModel(string $model, PrognosisInterface $prognosis): array
    {
        if ($model === 'robert-bock' && $prognosis instanceof Bock) {
            return $this->forRobertBock($prognosis);
        }

        if ($model === 'vo2max' && $prognosis instanceof VO2max && ! $prognosis->areValuesValid()) {
            return [[
                'type' => 'warning',
                'text' => sprintf(
                    $this->translator->trans('Effective VO2max must be between %u and %u.'),
                    VO2max::REASONABLE_VO2MAX_MINIMUM,
                    VO2max::REASONABLE_VO2MAX_MAXIMUM
                ),
            ]];
        }

        return [];
    }

    /**
     * @return non-empty-list<array{type: 'info'|'warning', text: string}>
     */
    private function forRobertBock(Bock $prognosis): array
    {
        $hints = [[
            'type' => 'info',
            'text' => sprintf(
                $this->translator->trans('The results give the constants K = %f and e = %f.'),
                $prognosis->getK(),
                $prognosis->getE()
            ),
        ]];

        if (! $prognosis->areValuesValid()) {
            $hints[] = [
                'type' => 'warning',
                'text' => sprintf(
                    $this->translator->trans('K must be between %u and %u, e between %f and %f.'),
                    Bock::K_LOWER_BOUND,
                    Bock::K_UPPER_BOUND,
                    Bock::E_LOWER_BOUND,
                    Bock::E_UPPER_BOUND
                ),
            ];
        }

        return $hints;
    }
}
