<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Data;

use App\Services\Import\Data\ActivityData;

final class ActivityDataFillFromTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var ActivityData
     */
    protected $FirstData;

    /**
     * @var ActivityData
     */
    protected $SecondData;

    protected function setUp(): void
    {
        $this->FirstData = new ActivityData();
        $this->SecondData = new ActivityData();
    }

    public function testWithEmptySecondObject(): void
    {
        $this->FirstData->Duration = 321;

        $this->FirstData->fillFrom($this->SecondData);

        $this->assertEquals(321, $this->FirstData->Duration);
    }

    public function testWithEmptyFirstObject(): void
    {
        $this->SecondData->Duration = 321;
        $this->SecondData->WithGoal = true;

        $this->FirstData->fillFrom($this->SecondData);

        $this->assertEquals(321, $this->FirstData->Duration);
        $this->assertTrue($this->FirstData->WithGoal);
    }
}
