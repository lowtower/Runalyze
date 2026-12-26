<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Performance;

/**
 * A fatigue weight of 2 is proposed for running by Morton et al. [2]. However, it may vary, see [3] and [4].
 *
 * @see [1] http://fellrnr.com/wiki/Modeling_Human_Performance#The_Banister_Model
 * @see [2] http://www.researchgate.net/publication/20910238_Modeling_human_performance_in_running
 * @see [3] http://www.ncbi.nlm.nih.gov/pmc/articles/PMC1974899/
 * @see [4] http://home.trainingpeaks.com/blog/article/the-science-of-the-performance-manager
 */
final readonly class BanisterModel extends AbstractPerformanceModel
{
    /**
     * @param array<int, float|int> $trimp TRIMP by day, 0 for today
     */
    public function __construct(array $trimp, int $fitnessDays = 42, int $fatigueDays = 7, int $fatigueWeight = 2)
    {
        parent::__construct($trimp, 1.0, exp(-1 / $fitnessDays), 1.0, exp(-1 / $fatigueDays), $fatigueWeight);
    }
}
