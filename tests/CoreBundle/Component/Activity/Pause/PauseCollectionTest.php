<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Pause;

use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\Pause;
use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\PauseCollection;

final class PauseCollectionTest extends \PHPUnit\Framework\TestCase
{
    protected PauseCollection $Collection;

    protected function setUp(): void
    {
        $this->Collection = new PauseCollection();
    }

    public function testConstructorWithSomeElements(): void
    {
        $this->Collection = new PauseCollection([
            new Pause(100, 10),
            new Pause(242, 17),
        ]);

        $this->assertCount(2, $this->Collection);
        $this->assertEquals(27, $this->Collection->getTotalDuration());
    }

    public function testEmptyCollection(): void
    {
        $this->assertCount(0, $this->Collection);
        $this->assertEquals(0, $this->Collection->getTotalDuration());
        $this->assertTrue($this->Collection->isEmpty());
        $this->assertFalse($this->Collection->offsetExists(0));
        $this->assertEmpty($this->Collection->getElements());
    }

    public function testDefaultArrayAccessors(): void
    {
        $this->assertCount(0, $this->Collection);
        $this->assertEmpty($this->Collection);

        $this->Collection[] = new Pause(100, 10);
        $this->Collection[] = new Pause(242, 17);

        $this->assertCount(2, $this->Collection);
        $this->assertNotEmpty($this->Collection);

        $this->assertSame(100, $this->Collection[0]->getTimeIndex());
        $this->assertSame(242, $this->Collection[1]->getTimeIndex());
    }

    public function testAddingPauses(): void
    {
        $this->Collection->add(new Pause(100, 10));
        $this->Collection->add(new Pause(242, 17));

        $this->assertCount(2, $this->Collection);
    }

    public function testConstructorWithBadTypes(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        // @phpstan-ignore argument.type (Intentionally invalid collection element to verify runtime validation.)
        new PauseCollection([
            new Pause(100, 10),
            'foobar',
        ]);
    }

    public function testOffsetSetWithBadType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        // @phpstan-ignore offsetAssign.valueType
        $this->Collection[] = 'foobar';
    }

    public function testRebasing(): void
    {
        $this->Collection->add(new Pause(10, 1));
        $this->Collection->add(new Pause(20, 1));
        $this->Collection->add(new Pause(30, 1));
        $this->Collection->offsetUnset(1);

        $this->Collection->rebase();

        $this->assertCount(2, $this->Collection);
        $this->assertSame(10, $this->Collection[0]->getTimeIndex());
        $this->assertSame(30, $this->Collection[1]->getTimeIndex());
    }

    public function testRebasingWithEmptyCollection(): void
    {
        $this->Collection->rebase();

        $this->assertEmpty($this->Collection->getElements());
    }
}
