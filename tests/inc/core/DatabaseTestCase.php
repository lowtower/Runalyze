<?php

declare(strict_types=1);

namespace Runalyze\Tests;

use DB;
use PDOforRunalyze;
use PHPUnit\Framework\TestCase;

/**
 * Isolates each database test in a transaction.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected PDOforRunalyze $DB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->DB = DB::getInstance();
        $this->DB->beginTransaction();
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->DB) && $this->DB->inTransaction()) {
                $this->DB->rollBack();
            }
        } finally {
            parent::tearDown();
        }
    }
}
