<?php

declare(strict_types=1);

namespace Runalyze\Tests\Profile\Sport\Mapping;

use Runalyze\Profile\FitSdk;
use Runalyze\Profile\Sport\Mapping\FitSdkMapping;
use Runalyze\Profile\Sport\SportProfile;

final class FitSdkMappingTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var FitSdkMapping
     */
    protected $Mapping;

    protected function setUp(): void
    {
        $this->Mapping = new FitSdkMapping();
    }

    public function testInternalMapping(): void
    {
        $this->assertEquals(SportProfile::GENERIC, $this->Mapping->toInternal(FitSdk\SportProfile::GENERIC));
        $this->assertEquals(SportProfile::RUNNING, $this->Mapping->toInternal(FitSdk\SportProfile::RUNNING));
        $this->assertEquals(SportProfile::CYCLING, $this->Mapping->toInternal(FitSdk\SportProfile::CYCLING));
        $this->assertEquals(SportProfile::CYCLING, $this->Mapping->toInternal(FitSdk\SportProfile::E_BIKING));
        $this->assertEquals(SportProfile::SWIMMING, $this->Mapping->toInternal(FitSdk\SportProfile::SWIMMING));
        $this->assertEquals(SportProfile::ROWING, $this->Mapping->toInternal(FitSdk\SportProfile::ROWING));
        $this->assertEquals(SportProfile::HIKING, $this->Mapping->toInternal(FitSdk\SportProfile::HIKING));
        $this->assertEquals(SportProfile::HIKING, $this->Mapping->toInternal(FitSdk\SportProfile::WALKING));
    }

    public function testDefaultInternalMapping(): void
    {
        $this->assertEquals(SportProfile::GENERIC, $this->Mapping->toInternal('foobar'));
    }
}
