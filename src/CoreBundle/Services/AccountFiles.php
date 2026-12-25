<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

/**
 * The files that the application stores for an account outside the database.
 */
final readonly class AccountFiles
{
    /**
     * Directories that hold files of all accounts, named "<account id>-...".
     */
    private const array SHARED_DIRECTORIES = [
        'backup-tool/backup',
        'backup-tool/import',
        'poster',
    ];

    public function __construct(
        #[Autowire(param: 'app.data_directory')]
        private string $dataDirectory,
        private Filesystem $filesystem,
    ) {}

    /**
     * @throws IOException if a file cannot be removed
     */
    public function remove(int $accountId): void
    {
        $directories = array_filter(
            array_map(fn (string $directory): string => $this->dataDirectory . '/' . $directory, self::SHARED_DIRECTORIES),
            is_dir(...)
        );

        if ($directories !== []) {
            $this->filesystem->remove(new Finder()->files()->depth(0)->name('~^' . $accountId . '-~')->in($directories));
        }

        $this->filesystem->remove($this->dataDirectory . '/import/accounts/' . $accountId);
    }
}
