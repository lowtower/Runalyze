<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Entity\Common;

use LogicException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Entity\Sport;

#[Group('default')]
final class RequiredIdTraitTest extends TestCase
{
    public function testSavedEntityReturnsItsId(): void
    {
        $sport = new Sport();
        new ReflectionProperty($sport, 'id')->setValue($sport, 7);

        $this->assertSame(7, $sport->requireId());
    }

    public function testUnsavedEntityIsRejected(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('has no id because it has not been saved yet.');

        new Sport()->requireId();
    }
}
