<?php

declare(strict_types=1);

namespace Runalyze\Model\Swimdata;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class LoopTest extends TestCase
{
    public function testSwimdataLoop(): void
    {
        $translator = new FakeTranslator();
        $Loop = new Loop(new Entity([
            Entity::STROKE => [25, 20, 15, 20],
            Entity::STROKETYPE => [2, 2, 2, 2],
        ], $translator), $translator);

        $Loop->nextStep();
        $this->assertSame(20, $Loop->stroke());
        $this->assertSame(2, $Loop->stroketype());

        $Loop->setStepSize(2);
        $Loop->nextStep();
        $this->assertSame(20, $Loop->stroke());
        $this->assertSame(2, $Loop->stroketype());

        $Loop->nextStep();
        $this->assertTrue($Loop->isAtEnd());
    }
}
