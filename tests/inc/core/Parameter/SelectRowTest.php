<?php

declare(strict_types=1);

namespace Runalyze\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class SelectRowTest extends TestCase
{
    protected SelectRow $object;

    protected function setUp(): void
    {
        $this->object = new SelectRow('foo', [
            'table' => 'table',
            'column' => 'col',
        ]);
    }

    public function testSet(): void
    {
        $this->assertEquals('foo', $this->object->value());

        $this->object->set(1);
        $this->assertEquals(1, $this->object->value());
    }

    public function testAnyValueIsAcceptedRegardlessOfOptions(): void
    {
        $selectRow = new SelectRow('1', [
            'table' => 'training',
            'column' => 'id',
        ]);

        $selectRow->set('999');

        $this->assertSame('999', $selectRow->value());
    }
}
