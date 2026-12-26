<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import\Data;

use Runalyze\Bundle\CoreBundle\Services\Import\Data\ContinuousData;

final class ContinuousDataFillFromTest extends \PHPUnit\Framework\TestCase
{
    protected ContinuousData $FirstData;

    protected ContinuousData $SecondData;

    protected function setUp(): void
    {
        $this->FirstData = new ContinuousData();
        $this->SecondData = new ContinuousData();
    }

    public function testThatMergeWorksWithEmptyObjects(): void
    {
        $this->FirstData->fillFrom($this->SecondData);

        foreach ($this->FirstData->getPropertyNamesOfArrays() as $property) {
            $this->assertEmpty(
                $this->FirstData->{$property},
                sprintf('Property "%s" should remain empty after merging two empty objects.', $property)
            );
        }
    }

    public function testWithDifferentArraySizes(): void
    {
        $this->FirstData->Time = [1, 2, 3];
        $this->SecondData->Distance = [1, 2, 3, 4];

        $this->expectException(\RuntimeException::class);

        $this->FirstData->fillFrom($this->SecondData);
    }

    public function testWithEmptySecondObject(): void
    {
        $this->FirstData->Time = [1, 2, 3];

        $this->FirstData->fillFrom($this->SecondData);

        $this->assertSame([1, 2, 3], $this->FirstData->Time);
    }

    public function testWithEmptyFirstObject(): void
    {
        $this->SecondData->Time = [1, 2, 3];

        $this->FirstData->fillFrom($this->SecondData);

        $this->assertEquals([1, 2, 3], $this->FirstData->Time);
        $this->assertNull($this->FirstData->IsAltitudeDataBarometric);
    }

    public function testThatBarometricAltitudeFromFirstObjectIsPreferred(): void
    {
        $this->FirstData->Altitude = [120, 125, 120];
        $this->FirstData->IsAltitudeDataBarometric = true;

        $this->SecondData->Altitude = [121, 124, 122];

        $this->FirstData->fillFrom($this->SecondData);

        $this->assertSame([120, 125, 120], $this->FirstData->Altitude);
        $this->assertTrue($this->FirstData->IsAltitudeDataBarometric);
    }

    public function testThatBarometricAltitudeFromSecondObjectIsPreferred(): void
    {
        $this->FirstData->Altitude = [120, 125, 120];
        $this->FirstData->IsAltitudeDataBarometric = false;

        $this->SecondData->Altitude = [121, 124, 122];
        $this->SecondData->IsAltitudeDataBarometric = true;

        $this->FirstData->fillFrom($this->SecondData);

        $this->assertSame([121, 124, 122], $this->FirstData->Altitude);
        $this->assertTrue($this->FirstData->IsAltitudeDataBarometric);
    }
}
