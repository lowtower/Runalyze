<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

final class ActivityUploadDirectory
{
    public function __construct(
        #[Autowire(param: 'app.data_directory')]
        private readonly string $dataDirectory,
        private readonly Filesystem $filesystem
    ) {}

    public function path(Account $account): string
    {
        return $this->dataDirectory . '/import/accounts/' . $account->getId();
    }

    public function create(Account $account): string
    {
        $path = $this->path($account);
        $this->filesystem->mkdir($path, 0700);

        return $path;
    }
}
