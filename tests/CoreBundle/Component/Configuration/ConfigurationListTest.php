<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\ConfigurationList;

#[Group('default')]
final class ConfigurationListTest extends TestCase
{
    public function testSimpleConstructor(): void
    {
        $list = new ConfigurationList([
            'foo' => 'bar',
        ]);

        $this->assertEquals('bar', $list->get('foo'));
    }

    public function testMerging(): void
    {
        $list = new ConfigurationList([
            'foo' => 1,
            'bar' => 2,
        ]);
        $list->mergeWith([
            'foo' => 42,
            'baz' => true,
        ]);

        $this->assertEquals(42, $list->get('foo'));
        $this->assertEquals(2, $list->get('bar'));
        $this->assertEquals(true, $list->get('baz'));
    }
}
