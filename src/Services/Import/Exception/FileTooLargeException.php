<?php

declare(strict_types=1);

namespace App\Services\Import\Exception;

/**
 * The file has a supported format, but needs more memory or time than allowed.
 */
class FileTooLargeException extends UnsupportedFileException {}
