<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Exception;

/**
 * The file seems valid, but the parser cannot read it completely.
 */
class UnexpectedContentException extends ParserException {}
