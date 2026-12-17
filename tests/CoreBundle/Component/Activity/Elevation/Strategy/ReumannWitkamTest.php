<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Elevation\Strategy;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Elevation\Strategy\ReumannWitkam;
use RuntimeException;

#[Group('default')]
final class ReumannWitkamTest extends TestCase
{
    public function testUnimplementedStrategyThrows(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Not implemented.');
        $strategy = new ReumannWitkam([0, 2, 4, 6, 5, 7, 4, 8, 10, 0]);
        $strategy->runSmoothing();
    }
}
