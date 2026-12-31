<?php

declare(strict_types=1);

namespace App\Services\Import;

use App\Services\Import\Exception\DamagedFileException;
use App\Services\Import\Exception\FileTooLargeException;
use App\Services\Import\Exception\InstallationSpecificException;
use App\Services\Import\Exception\InvalidDataException;
use App\Services\Import\Exception\UnexpectedContentException;
use App\Services\Import\Exception\UnsupportedFileException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * The messages of the exceptions are technical and only meant for the log.
 */
final readonly class ImportFailureDescriber
{
    public function __construct(
        private TranslatorInterface $translator
    ) {}

    public function describe(string $fileName, Throwable $exception): string
    {
        return sprintf('%s: %s', pathinfo($fileName, PATHINFO_BASENAME), $this->reason($exception));
    }

    private function reason(Throwable $exception): string
    {
        return match (true) {
            $exception instanceof FileTooLargeException => $this->translator->trans('The file is too large or contains too much data.'),
            $exception instanceof UnsupportedFileException => $this->translator->trans('The file format is not supported, or the file contains no activity data.'),
            $exception instanceof InstallationSpecificException => $this->translator->trans('The server is not set up correctly for this file type. Please inform the administrator.'),
            $exception instanceof UnexpectedContentException => $this->translator->trans('The file could not be read completely.'),
            $exception instanceof DamagedFileException, $exception instanceof InvalidDataException => $this->translator->trans('The file is damaged or contains invalid values.'),
            default => $this->translator->trans('The file could not be imported.'),
        };
    }
}
