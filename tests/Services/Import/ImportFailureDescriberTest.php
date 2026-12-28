<?php

declare(strict_types=1);

namespace App\Tests\Services\Import;

use App\Services\Import\Exception\DamagedFileException;
use App\Services\Import\Exception\FileTooLargeException;
use App\Services\Import\Exception\InstallationSpecificException;
use App\Services\Import\Exception\InvalidDataException;
use App\Services\Import\Exception\ParserException;
use App\Services\Import\Exception\UnexpectedContentException;
use App\Services\Import\Exception\UnsupportedFileException;
use App\Services\Import\ImportFailureDescriber;
use DivisionByZeroError;
use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

#[Group('default')]
final class ImportFailureDescriberTest extends TestCase
{
    #[DataProvider('provideFailures')]
    public function testDescribesTheFailureWithoutTechnicalDetails(Exception $exception, string $expected): void
    {
        $describer = new ImportFailureDescriber(new IdentityTranslator());

        $this->assertSame('run.fit: ' . $expected, $describer->describe('/var/import/run.fit', $exception));
    }

    /**
     * @return iterable<string, array{Exception, string}>
     */
    public static function provideFailures(): iterable
    {
        yield 'too large' => [new FileTooLargeException('details'), 'The file is too large or contains too much data.'];
        yield 'unsupported' => [new UnsupportedFileException('details'), 'The file format is not supported, or the file contains no activity data.'];
        yield 'installation' => [new InstallationSpecificException('details'), 'The server is not set up correctly for this file type. Please inform the administrator.'];
        yield 'unexpected content' => [new UnexpectedContentException('details'), 'The file could not be read completely.'];
        yield 'damaged' => [new DamagedFileException(new DivisionByZeroError()), 'The file is damaged or contains invalid values.'];
        yield 'invalid data' => [new InvalidDataException('details'), 'The file is damaged or contains invalid values.'];
        yield 'other parser problem' => [new ParserException('details'), 'The file could not be imported.'];
        yield 'any other exception' => [new Exception('details'), 'The file could not be imported.'];
    }
}
