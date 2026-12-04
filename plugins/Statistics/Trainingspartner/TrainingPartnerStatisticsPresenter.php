<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Trainingspartner;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsFilterFactory;
use Runalyze\Bundle\CoreBundle\Plugin\Statistics\StatisticsInterface;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class TrainingPartnerStatisticsPresenter implements StatisticsInterface
{
    public const string KEY = 'RunalyzePluginStat_Trainingspartner';

    public function __construct(
        private StatisticsFilterFactory $filterFactory,
        private TrainingRepository $trainingRepository,
        private TranslatorInterface $translator
    ) {}

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getName(): string
    {
        return $this->translator->trans('Training partner');
    }

    public function getDescription(?Account $account = null): string
    {
        return $this->translator->trans('How often did you train with whom?');
    }

    public function getTemplate(): string
    {
        return '@Trainingspartner/statistics.html.twig';
    }

    public function present(Account $account, Plugin $installation, InputBag $query): array
    {
        $filter = $this->filterFactory->fromQuery($account, $query);
        $sport = $filter['sport'];
        $year = $filter['years'][$filter['year']] ?? (string) $filter['year'];
        $total = 0;
        $withPartner = 0;
        $counts = [];

        $activities = $this->trainingRepository->findTrainingPartnersFor(
            $account,
            $sport > 0 ? $sport : null,
            $filter['from'],
            $filter['until']
        );
        foreach ($activities as $partners) {
            ++$total;
            if ($partners === '') {
                continue;
            }

            ++$withPartner;
            foreach (explode(',', $partners) as $partner) {
                $name = trim($partner);
                $counts[$name] = ($counts[$name] ?? 0) + 1;
            }
        }

        arsort($counts, SORT_NUMERIC);
        $rows = [];
        foreach ($counts as $name => $count) {
            $rows[$count][] = $name;
        }

        $summary = sprintf($this->translator->trans('You have trained <strong>%sx</strong> in total and out of that <strong>%sx</strong> with a training partner, '), $total, $withPartner)
            . sprintf($this->translator->trans('that are <strong>%s</strong> &#37;.'), $total === 0 ? 0 : round(100 * $withPartner / $total));

        return [
            'pluginId' => $installation->getId(),
            'filter' => $filter,
            'title' => $this->getName() . ': ' . ($sport > 0 ? $filter['sports'][$sport] . ', ' : '') . $year,
            'yearLabel' => $year,
            'tableTitle' => $this->translator->trans('All training partners'),
            'emptyMessage' => $this->translator->trans('You have only trained on your own.'),
            'rows' => $rows,
            'summary' => $summary,
        ];
    }
}
