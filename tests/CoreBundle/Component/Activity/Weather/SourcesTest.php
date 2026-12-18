<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Weather;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\Sources;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class SourcesTest extends TestCase
{
    public function testThatStringsAreDefined(): void
    {
        foreach (Sources::getEnum() as $id) {
            $stringValue = Sources::stringFor($id, new FakeTranslator());
            $this->assertIsString($stringValue, "stringFor() should return a string for ID {$id}");
        }
    }

    public function testInvalidSourceIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Sources::stringFor(-1, new FakeTranslator());
    }
}
