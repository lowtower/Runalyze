<?php

declare(strict_types=1);

namespace App\Component\Licensing;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

final readonly class ComponentInventory
{
    public function __construct(
        private Filesystem $filesystem,
        #[Autowire(param: 'kernel.project_dir')]
        private string $projectDirectory,
    ) {}

    /**
     * @return list<array{name: string, version: string, license: string}>
     */
    public function phpPackages(): array
    {
        /** @var array{packages: list<array{name: string, version: string, license?: list<string>}>} $lock */
        $lock = json_decode($this->filesystem->readFile($this->projectDirectory . '/composer.lock'), true, flags: JSON_THROW_ON_ERROR);

        return array_map(static fn (array $package): array => [
            'name' => $package['name'],
            'version' => $package['version'],
            'license' => implode(' / ', $package['license'] ?? []),
        ], $lock['packages']);
    }

    /**
     * @return list<array{name: string, version: string, license: string}>
     */
    public function frontendPackages(): array
    {
        $packages = [];
        foreach (['third-party-licenses.json', 'third-party-notices.json'] as $file) {
            $path = $this->projectDirectory . '/public/build/' . $file;
            if (! is_file($path)) {
                continue;
            }
            /** @var list<array{name: string, version: string, identifier?: string}> $entries */
            $entries = json_decode($this->filesystem->readFile($path), true, flags: JSON_THROW_ON_ERROR);
            foreach ($entries as $entry) {
                $key = $entry['name'] . '@' . $entry['version'];
                $packages[$key] ??= [
                    'name' => $entry['name'],
                    'version' => $entry['version'],
                    'license' => $entry['identifier'] ?? '',
                ];
            }
        }
        ksort($packages);

        return array_values($packages);
    }
}
