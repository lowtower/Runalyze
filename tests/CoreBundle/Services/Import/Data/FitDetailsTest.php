<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import\Data;

use Runalyze\Bundle\CoreBundle\Services\Import\Data\FitDetails;

final class FitDetailsTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var FitDetails
     */
    protected $FirstDetails;

    /**
     * @var FitDetails
     */
    protected $SecondDetails;

    protected function setUp(): void
    {
        $this->FirstDetails = new FitDetails();
        $this->SecondDetails = new FitDetails();
    }

    public function testThatMergeWorksWithEmptyObjects(): void
    {
        $this->FirstDetails->fillFrom($this->SecondDetails);

        $this->assertEquals(new FitDetails(), $this->FirstDetails);
    }

    public function testMissingDetailsAreTakenOver(): void
    {
        $this->SecondDetails->LoadPeak = 78;
        $this->SecondDetails->AnaerobicTrainingEffect = 1.2;

        $this->FirstDetails->fillFrom($this->SecondDetails);

        $this->assertSame(78, $this->FirstDetails->LoadPeak);
        $this->assertSame(1.2, $this->FirstDetails->AnaerobicTrainingEffect);
    }

    public function testMergingPerformanceCondition(): void
    {
        $this->FirstDetails->PerformanceCondition = 3;
        $this->SecondDetails->PerformanceConditionEnd = -1;

        $this->FirstDetails->fillFrom($this->SecondDetails);

        $this->assertSame(3, $this->FirstDetails->PerformanceCondition);
        $this->assertEquals(-1, $this->FirstDetails->PerformanceConditionEnd);
    }
}
