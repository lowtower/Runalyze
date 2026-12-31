<?php

declare(strict_types=1);

namespace App\Component\Installation;

use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final readonly class DisposableDomainGitSource
{
    public function __construct(
        private string $repository = 'https://github.com/disposable/disposable-email-domains.git'
    ) {}

    /**
     * @return array{string, list<array{name: string, type: string, sha: string}>}
     */
    public function resolve(): array
    {
        $filesystem = new Filesystem();
        $directory = $filesystem->tempnam(sys_get_temp_dir(), 'runalyze-domains-');
        try {
            $filesystem->remove($directory);
            $this->git(['clone', '--bare', '--depth=1', '--single-branch', '--branch', 'master', $this->repository, $directory]);
            $revision = trim($this->git(['-C', $directory, 'rev-parse', 'HEAD']));
            $tree = $this->git(['-C', $directory, 'ls-tree', 'HEAD', '--', 'domains.txt', 'LICENSE']);
            $files = [];
            foreach (explode("\n", trim($tree)) as $entry) {
                if (preg_match('/^100(?:644|755) blob ([a-f0-9]{40})\t(domains\.txt|LICENSE)$/D', $entry, $matches) === 1) {
                    $files[] = [
                        'name' => $matches[2],
                        'type' => 'file',
                        'sha' => $matches[1],
                    ];
                }
            }

            return [$revision, $files];
        } finally {
            $filesystem->remove($directory);
        }
    }

    /**
     * @param list<string> $arguments
     */
    private function git(array $arguments): string
    {
        $process = new Process(['git', '-c', 'credential.helper=', '-c', 'http.extraHeader=', ...$arguments], env: [
            'GIT_TERMINAL_PROMPT' => '0',
            'GIT_CONFIG_NOSYSTEM' => '1',
            'GIT_CONFIG_GLOBAL' => '/dev/null',
        ]);
        $process->setTimeout(45);
        if ($process->run() !== 0) {
            throw new RuntimeException('Could not resolve the disposable-domain source through Git.');
        }

        return $process->getOutput();
    }
}
