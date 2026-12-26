<?php

declare(strict_types=1);

namespace App\Services\Import\Exception;

/**
 * The installation has a problem, the file itself is probably fine.
 */
class InstallationSpecificException extends ParserException {}
