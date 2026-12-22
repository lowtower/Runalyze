<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Environment;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class QuietShellVerbosityTraitTest extends TestCase
{
    use QuietShellVerbosityTrait;

    private string|false $originalShellVerbosity;

    protected function setUp(): void
    {
        $this->originalShellVerbosity = getenv('SHELL_VERBOSITY');
    }

    protected function tearDown(): void
    {
        putenv($this->originalShellVerbosity === false ? 'SHELL_VERBOSITY' : 'SHELL_VERBOSITY=' . $this->originalShellVerbosity);
    }

    #[TestWith(['SHELL_VERBOSITY', false])]
    #[TestWith(['SHELL_VERBOSITY=2', '2'])]
    public function testPreviousStateIsRestored(string $assignment, string|false $expected): void
    {
        putenv($assignment);

        $this->poisonShellVerbosityAsQuiet();
        $this->assertSame('-1', getenv('SHELL_VERBOSITY'));

        $this->restoreShellVerbosity();
        $this->assertSame($expected, getenv('SHELL_VERBOSITY'));
    }
}
