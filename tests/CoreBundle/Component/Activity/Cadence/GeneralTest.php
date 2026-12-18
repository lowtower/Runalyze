<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Cadence;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Cadence\General;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class GeneralTest extends TestCase
{
    public function testValue(): void
    {
        $Cadence = new General(new FakeTranslator(), 90);

        $this->assertSame(90, $Cadence->value());
    }
}
