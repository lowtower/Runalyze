<?php

declare(strict_types=1);

namespace App\Services;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

class DisposableDomainProvider
{
    /**
     * The list downloaded by the weekly job of a server precedes the one of the release.
     *
     * @var list<string>
     */
    private const array FILES = [
        'var/email/disposable-domains.txt',
        'data/email/disposable-domains.txt',
    ];

    /**
     * @var array<string, bool>|null
     */
    private ?array $domains = null;

    public function __construct(
        #[Autowire(param: 'kernel.project_dir')]
        private readonly string $projectDir
    ) {}

    /**
     * @return array<string, bool>
     */
    public function getDomains(): array
    {
        if ($this->domains !== null) {
            return $this->domains;
        }

        foreach (self::FILES as $file) {
            $domains = $this->readDomains($this->projectDir . '/' . $file);
            if ($domains !== []) {
                return $this->domains = $domains;
            }
        }

        return $this->domains = $this->getFallback();
    }

    /**
     * @return array<string, bool>
     */
    private function readDomains(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $lines = @file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            return [];
        }

        return array_fill_keys(array_filter(array_map(trim(...), $lines), static fn (string $domain): bool => $domain !== ''), true);
    }

    /**
     * @return array<string, bool>
     */
    private function getFallback(): array
    {
        return [
            'tempmail.com' => true,
            'guerrillamail.com' => true,
            '10minutemail.com' => true,
            'mailinator.com' => true,
            'temp-mail.org' => true,
            'throwaway.email' => true,
        ];
    }
}
