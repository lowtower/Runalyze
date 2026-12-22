<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class ActivityUploadDirectory
{
    public function __construct(
        #[Autowire(param: 'app.data_directory')]
        private string $dataDirectory,
        private Filesystem $filesystem
    ) {}

    public function path(Account $account): string
    {
        return $this->dataDirectory . '/import/accounts/' . $account->getId();
    }

    /**
     * @throws FileException
     * @throws IOException
     */
    public function store(Account $account, UploadedFile $file, string $name): bool
    {
        $directory = $this->create($account);
        $target = $directory . '/' . $name;
        $staged = $file->move($directory, '.upload-' . bin2hex(random_bytes(16)));
        try {
            // Publish the complete file without replacing a concurrent upload or following a link.
            if (@link($staged->getPathname(), $target)) {
                return true;
            }

            if (file_exists($target) || is_link($target)) {
                return false;
            }

            throw new IOException('Unable to publish the staged activity.');
        } finally {
            $this->filesystem->remove($staged->getPathname());
        }
    }

    private function create(Account $account): string
    {
        $path = $this->path($account);
        $this->filesystem->mkdir($path, 0700);

        return $path;
    }
}
