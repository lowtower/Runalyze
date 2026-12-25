<?php

declare(strict_types=1);

namespace Runalyze\Model\Route;

final class EntityTest extends \PHPUnit\Framework\TestCase
{
    protected function simpleObject(): \Runalyze\Model\Route\Entity
    {
        return new Entity([
            Entity::NAME => 'Test route',
            Entity::CITIES => 'City A - City B',
            Entity::DISTANCE => 3.14,
            Entity::ELEVATION => 20,
            Entity::ELEVATION_UP => 20,
            Entity::ELEVATION_DOWN => 15,
            Entity::GEOHASHES => ['u1xjhpfe7yvs', 'u1xjhzdtjx62'],
            Entity::ELEVATIONS_ORIGINAL => [195, 210],
            Entity::ELEVATIONS_CORRECTED => [200, 220],
            Entity::ELEVATIONS_SOURCE => 'unknown',
            Entity::IN_ROUTENET => 1,
        ]);
    }

    public function testEmptyObject(): void
    {
        $T = new Entity();

        $this->assertFalse($T->hasPositionData());
        $this->assertFalse($T->has(Entity::NAME));
        $this->assertFalse($T->has(Entity::DISTANCE));
    }

    public function testSimpleObject(): void
    {
        $T = $this->simpleObject();

        $this->assertSame('Test route', $T->name());
        $this->assertEquals(['City A', 'City B'], explode(' - ', (string) $T->get(Entity::CITIES)));
        $this->assertEqualsWithDelta(3.14, $T->get(Entity::DISTANCE), PHP_FLOAT_EPSILON);
        $this->assertSame(20, $T->elevation());
        $this->assertSame(20, $T->elevationUp());
        $this->assertSame(15, $T->elevationDown());
        $this->assertEquals(['u1xjhpfe7yvs', 'u1xjhzdtjx62'], $T->get(Entity::GEOHASHES));
        $this->assertEquals([195, 210], $T->elevationsOriginal());
        $this->assertEquals([200, 220], $T->elevationsCorrected());
        $this->assertEquals('unknown', $T->get(Entity::ELEVATIONS_SOURCE));
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1172
     */
    public function testPossibilityOfTooLargeCorrectedElevations(): void
    {
        $Object = new Entity([
            Entity::GEOHASHES => ['u1xjhxf507s1', 'u1xjhxf6b7s9', 'u1xjhxfd8jyw', 'u1xjhxfdx0cw', 'u1xjhxffrhw4', 'u1xjhxg4r0du', 'u1xjhxg6p6bq', 'u1xjhxgdn0fk', 'u1xjhxgcvgh0', 'u1xjhxu1tytn', 'u1xjhxu3s0j8'],
            Entity::ELEVATIONS_ORIGINAL => [240, 238, 240, 238, 238, 237, 236, 237, 240, 248, 259],
            Entity::ELEVATIONS_CORRECTED => [240, 240, 240, 240, 240, 237, 237, 237, 237, 237, 259, 259, 259, 259, 259],
        ]);

        $this->assertSame(11, $Object->num());
        $this->assertCount(11, $Object->elevationsCorrected());
    }
}
