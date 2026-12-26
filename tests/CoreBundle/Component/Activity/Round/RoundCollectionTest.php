<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Round;

use Runalyze\Bundle\CoreBundle\Component\Activity\Round\Round;
use Runalyze\Bundle\CoreBundle\Component\Activity\Round\RoundCollection;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class RoundCollectionTest extends \PHPUnit\Framework\TestCase
{
    protected RoundCollection $Collection;

    protected function setUp(): void
    {
        $this->Collection = new RoundCollection();
    }

    public function testConstructorWithSomeElements(): void
    {
        $this->Collection = new RoundCollection([
            new Round(1.0, 285),
            new Round(1.0, 260),
        ]);

        $this->assertCount(2, $this->Collection);
        $this->assertEqualsWithDelta(2.0, $this->Collection->getTotalDistance(), PHP_FLOAT_EPSILON);
        $this->assertEquals(545, $this->Collection->getTotalDuration());
    }

    public function testDefaultConstructor(): void
    {
        $this->assertCount(0, $this->Collection);
        $this->assertEqualsWithDelta(0.0, $this->Collection->getTotalDistance(), PHP_FLOAT_EPSILON);
        $this->assertEquals(0, $this->Collection->getTotalDuration());
        $this->assertTrue($this->Collection->isEmpty());
        $this->assertFalse($this->Collection->offsetExists(0));
        $this->assertEmpty($this->Collection->getElements());
    }

    public function testDefaultArrayAccessors(): void
    {
        $this->assertCount(0, $this->Collection);
        $this->assertEmpty($this->Collection);

        $this->Collection[] = new Round(1.0, 285);
        $this->Collection[] = new Round(1.0, 260);

        $this->assertCount(2, $this->Collection);
        $this->assertNotEmpty($this->Collection);

        $this->assertEquals(285, $this->Collection[0]->getDuration());
        $this->assertEquals(260, $this->Collection[1]->getDuration());
    }

    public function testAddingRounds(): void
    {
        $this->Collection->add(new Round(1.0, 285));
        $this->Collection->add(new Round(1.0, 260));

        $this->assertCount(2, $this->Collection);
    }

    public function testRoundingDurations(): void
    {
        $this->Collection->add(new Round(1.0, 285.12));
        $this->Collection->add(new Round(1.0, 260.74));
        $this->Collection->roundDurations();

        $this->assertEquals(285, $this->Collection[0]->getDuration());
        $this->assertEquals(261, $this->Collection[1]->getDuration());
    }

    public function testConstructorWithBadTypes(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        // @phpstan-ignore argument.type (Intentionally invalid collection element to verify runtime validation.)
        new RoundCollection([
            new Round(1.0, 255),
            'foobar',
        ]);
    }

    public function testOffsetSetWithBadType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        // @phpstan-ignore offsetAssign.valueType (Intentionally invalid round to verify runtime validation.)
        $this->Collection[] = 'foobar';
    }

    public function testComparison(): void
    {
        $this->Collection->add(new Round(1.0, 285));
        $this->Collection->add(new Round(1.0, 260));

        $this->assertTrue($this->Collection->isEqualTo(clone $this->Collection));
        $this->assertFalse($this->Collection->isEqualTo(new RoundCollection()));
    }

    public function testClearingCollection(): void
    {
        $this->Collection->add(new Round(1.0, 285));
        $this->Collection->clear();

        $this->assertTrue($this->Collection->isEmpty());
        $this->assertCount(0, $this->Collection);
    }
}
