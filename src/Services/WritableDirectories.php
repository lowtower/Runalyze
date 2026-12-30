<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class WritableDirectories
{
    /**
     * Directories that must exist after the installation.
     *
     * @var list<string>
     */
    public const array REQUIRED = [
        'data/backup-tool/backup/',
        'data/backup-tool/import/',
        'data/cache/',
        'data/import/',
        'data/poster/',
        'data/sessions/',
        'var/cache/',
        'var/log/',
        'var/poster/',
        'var/queue/',
        'var/tmp/',
    ];

    /**
     * Directories that the application creates when it needs them.
     *
     * @var list<string>
     */
    private const array CREATED_ON_DEMAND = [
        'var/lock/',
        'var/share/',
    ];

    public function __construct(
        #[Autowire(param: 'kernel.project_dir')]
        private string $projectDirectory,
    ) {}

    /**
     * @throws RuntimeException if a directory cannot be created
     */
    public function createRuntimeDirectories(): void
    {
        foreach ([...self::REQUIRED, 'data/views/', 'var/email/', 'var/sessions/'] as $directory) {
            $path = $this->projectDirectory . '/' . $directory;
            if (! is_dir($path) && ! @mkdir($path, 0777, true) && ! is_dir($path)) {
                throw new RuntimeException('Could not create runtime directory: ' . $directory);
            }
        }
    }

    /**
     * @return list<string> directories, relative to the project, that are missing or that this process cannot write to
     */
    public function findUnwritable(): array
    {
        $existing = array_filter(
            self::CREATED_ON_DEMAND,
            fn (string $directory): bool => file_exists($this->projectDirectory . '/' . $directory)
        );

        return array_values(array_filter(
            [...self::REQUIRED, ...$existing],
            fn (string $directory): bool => ! is_writable($this->projectDirectory . '/' . $directory)
        ));
    }
}
