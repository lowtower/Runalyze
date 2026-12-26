<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Prognose;

use Runalyze\Bundle\CoreBundle\Component\Html\MessageRenderer;
use Runalyze\Bundle\CoreBundle\Model\Prognosis\Bock;
use Runalyze\Bundle\CoreBundle\Model\Prognosis\PrognosisInterface;
use Runalyze\Bundle\CoreBundle\Model\Prognosis\VO2max;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class PrognoseCalculatorModelHintRenderer
{
    public function __construct(
        private TranslatorInterface $translator
    ) {}

    public function render(string $model, PrognosisInterface $prognosis): string
    {
        if ($model === 'robert-bock' && $prognosis instanceof Bock) {
            return $this->renderRobertBock($prognosis);
        }

        if ($model === 'vo2max' && $prognosis instanceof VO2max && ! $prognosis->areValuesValid()) {
            return MessageRenderer::warning(sprintf(
                $this->translator->trans('Effective VO2max must be between %u and %u.'),
                VO2max::REASONABLE_VO2MAX_MINIMUM,
                VO2max::REASONABLE_VO2MAX_MAXIMUM
            ));
        }

        return '';
    }

    private function renderRobertBock(Bock $prognosis): string
    {
        $html = MessageRenderer::info(sprintf(
            $this->translator->trans('The results give the constants K = %f and e = %f.'),
            $prognosis->getK(),
            $prognosis->getE()
        )) . '<br>';

        if (! $prognosis->areValuesValid()) {
            $html .= MessageRenderer::warning(sprintf(
                $this->translator->trans('K must be between %u and %u, e between %f and %f.'),
                Bock::K_LOWER_BOUND,
                Bock::K_UPPER_BOUND,
                Bock::E_LOWER_BOUND,
                Bock::E_UPPER_BOUND
            ));
        }

        return $html;
    }
}
