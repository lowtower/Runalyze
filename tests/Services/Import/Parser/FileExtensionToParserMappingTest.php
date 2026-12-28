<?php

declare(strict_types=1);

namespace App\Tests\Services\Import\Parser;

use App\Services\Import\Parser\FileExtensionToParserMapping;
use App\Services\Import\Parser\ParserInterface;
use App\Services\Import\Parser\Tcx;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('import')]
final class FileExtensionToParserMappingTest extends \PHPUnit\Framework\TestCase
{
    private FileExtensionToParserMapping $Mapping;

    protected function setUp(): void
    {
        $this->Mapping = new FileExtensionToParserMapping();
    }

    public function testInvalidExtension(): void
    {
        $this->assertNull($this->Mapping->getParserClassFor('foobar'));
    }

    public function testThatMappingIsCaseInsensitive(): void
    {
        $this->assertEquals(Tcx::class, $this->Mapping->getParserClassFor('tcx'));
        $this->assertEquals(Tcx::class, $this->Mapping->getParserClassFor('TCX'));
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('mappedParsers')]
    public function testThatAllMappedParsersExist(string $extension, string $class): void
    {
        $this->assertSame($class, $this->Mapping->getParserClassFor($extension));
        $this->assertInstanceOf(ParserInterface::class, new $class());
    }

    /**
     * @return iterable<string, array{string, class-string}>
     */
    public static function mappedParsers(): iterable
    {
        foreach (FileExtensionToParserMapping::MAPPING as $extension => $class) {
            yield $extension => [$extension, $class];
        }
    }
}
