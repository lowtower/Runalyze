<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Dataset\LegacyMetadataCache;

#[Group('default')]
final class LegacyMetadataCacheTest extends TestCase
{
    public function testRowsAreScopedByAccountTableAndOrder(): void
    {
        $cache = new LegacyMetadataCache();
        $ascending = [
            1 => [
                'name' => 'A',
            ],
            2 => [
                'name' => 'B',
            ],
        ];
        $descending = array_reverse($ascending, true);

        $cache->store('sport', 1, 'ASC', $ascending);
        $cache->store('sport', 2, 'DESC', []);
        $cache->store('equipment', 1, '', []);

        $this->assertSame($ascending, $cache->rows('sport', 1));
        $this->assertSame($ascending, $cache->rows('sport', 1, 'ASC'));
        $this->assertNull($cache->rows('sport', 1, 'DESC'));
        $this->assertSame([], $cache->rows('sport', 2, 'DESC'));
        $this->assertSame([], $cache->rows('equipment', 1));
        $this->assertNull($cache->rows('sport', 3));

        $cache->store('sport', 1, 'DESC', $descending);

        $this->assertNull($cache->rows('sport', 1, 'ASC'));
        $this->assertSame($descending, $cache->rows('sport', 1, 'DESC'));
    }

    public function testInvalidationRemovesOnlyTheRequestedEntries(): void
    {
        $cache = new LegacyMetadataCache();
        $cache->store('sport', 1, 'ASC', []);
        $cache->store('sport', 2, 'DESC', []);
        $cache->store('equipment', 1, '', []);

        $cache->clearAccount('sport', 1);

        $this->assertNull($cache->rows('sport', 1, 'ASC'));
        $this->assertSame([], $cache->rows('sport', 2, 'DESC'));
        $this->assertSame([], $cache->rows('equipment', 1));

        $cache->clearTable('sport');

        $this->assertNull($cache->rows('sport', 2));
        $this->assertSame([], $cache->rows('equipment', 1));

        $cache->clear();

        $this->assertNull($cache->rows('equipment', 1));
    }

    public function testResetClearsAllAccountsAndTablesWithoutAffectingOtherInstances(): void
    {
        $cache = new LegacyMetadataCache();
        $other = new LegacyMetadataCache();
        $cache->store('sport', 1, 'ASC', []);
        $cache->store('sport', 2, 'DESC', []);
        $cache->store('equipment', 1, '', []);
        $other->store('sport', 1, 'ASC', []);

        $cache->reset();

        $this->assertNull($cache->rows('sport', 1));
        $this->assertNull($cache->rows('sport', 2));
        $this->assertNull($cache->rows('equipment', 1));
        $this->assertSame([], $other->rows('sport', 1));

        $cache->store('sport', 1, 'ASC', []);

        $this->assertSame([], $cache->rows('sport', 1, 'ASC'));
    }

    public function testExplicitInstancesAreIndependentOfTheSharedCompatibilityInstance(): void
    {
        $cache = new LegacyMetadataCache();
        $cache->store('sport', 1, '', []);

        $this->assertNull(new LegacyMetadataCache()->rows('sport', 1));
        $this->assertNotSame($cache, LegacyMetadataCache::shared());
        $this->assertSame(LegacyMetadataCache::shared(), LegacyMetadataCache::shared());
    }
}
