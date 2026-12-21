<?php

declare(strict_types=1);

namespace Runalyze\Tests\Sports\EnergyExpenditure;

use Runalyze\Athlete;
use Runalyze\Profile\Athlete\Gender;
use Runalyze\Sports\EnergyExpenditure\HeartRateBasedEstimator;

final class HeartRateBasedEstimatorTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @see http://fitnowtraining.com/2012/01/formula-for-calories-burned/
     */
    public function testExampleFromFitNowTraining(): void
    {
        $estimator = new HeartRateBasedEstimator(
            new Athlete(
                Gender::MALE,
                null,
                null,
                70.3,
                (int) date('Y') - 49
            )
        );

        $this->assertEqualsWithDelta(489, 60 * $estimator->getExpenditurePerMinute(148)->getValue(), 1.0);
    }
}
