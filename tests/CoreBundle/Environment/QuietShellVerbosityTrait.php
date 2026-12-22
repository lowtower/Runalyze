<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Environment;

use PHPUnit\Framework\Attributes\After;

trait QuietShellVerbosityTrait
{
    /**
     * Null means that the variable was not changed, false that it was not set before.
     */
    private string|false|null $previousShellVerbosity = null;

    private function poisonShellVerbosityAsQuiet(): void
    {
        $this->previousShellVerbosity ??= getenv('SHELL_VERBOSITY');
        putenv('SHELL_VERBOSITY=-1');
    }

    #[After]
    protected function restoreShellVerbosity(): void
    {
        if ($this->previousShellVerbosity === null) {
            return;
        }

        putenv($this->previousShellVerbosity === false ? 'SHELL_VERBOSITY' : 'SHELL_VERBOSITY=' . $this->previousShellVerbosity);
        $this->previousShellVerbosity = null;
    }
}
