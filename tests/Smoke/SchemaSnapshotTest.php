<?php

declare(strict_types=1);

namespace App\Tests\Smoke;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class SchemaSnapshotTest extends TestCase
{
    public function testSnapshotContainsOnlyFreshSchemaStatements(): void
    {
        $sql = file_get_contents(dirname(__DIR__, 2) . '/migrations/structure.sql');
        $this->assertIsString($sql);

        $this->assertDoesNotMatchRegularExpression('/^\s*(DROP|USE|CREATE\s+DATABASE|INSERT|REPLACE|TRUNCATE)\b/im', $sql);
        $this->assertDoesNotMatchRegularExpression('/\bDEFINER\s*=|\bAUTO_INCREMENT\s*=/i', $sql);
        $this->assertSame(31, preg_match_all('/^CREATE TABLE\b/im', $sql));
        $this->assertSame(31, preg_match_all('/\bFOREIGN KEY\s*\(/i', $sql));
        $this->assertSame(1, preg_match_all('/^CREATE TRIGGER\b/im', $sql));
    }
}
