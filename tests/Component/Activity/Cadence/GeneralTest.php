<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\Cadence;

use App\Component\Activity\Cadence\General;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class GeneralTest extends TestCase
{
    public function testValue(): void
    {
        $Cadence = new General(new FakeTranslator(), 90);

        $this->assertSame(90, $Cadence->value());
    }
}
