<?php

declare(strict_types=1);

namespace App\Tests\Services;

use App\Services\DisposableDomainProvider;
use PHPUnit\Framework\TestCase;

final class DisposableDomainProviderTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/disposable_provider_' . uniqid();

        mkdir($this->tempDir . '/data/email', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->deleteDir($this->tempDir);
    }

    public function testLoadsDomainsFromFile(): void
    {
        file_put_contents(
            $this->tempDir . '/data/email/disposable-domains.txt',
            "custom-disposable.example\n"
        );

        $provider = new DisposableDomainProvider($this->tempDir);
        $domains = $provider->getDomains();

        $this->assertArrayHasKey('custom-disposable.example', $domains);
        $this->assertArrayNotHasKey('mailinator.com', $domains);
    }

    public function testPrefersTheListDownloadedOnTheServer(): void
    {
        mkdir($this->tempDir . '/var/email', 0777, true);
        file_put_contents($this->tempDir . '/data/email/disposable-domains.txt', "release.example\n");
        file_put_contents($this->tempDir . '/var/email/disposable-domains.txt', "server.example\n");

        $this->assertSame([
            'server.example' => true,
        ], new DisposableDomainProvider($this->tempDir)->getDomains());
    }

    public function testIgnoresAnEmptyServerList(): void
    {
        mkdir($this->tempDir . '/var/email', 0777, true);
        file_put_contents($this->tempDir . '/data/email/disposable-domains.txt', "release.example\n");
        file_put_contents($this->tempDir . '/var/email/disposable-domains.txt', "\n");

        $this->assertSame([
            'release.example' => true,
        ], new DisposableDomainProvider($this->tempDir)->getDomains());
    }

    public function testFallbackWhenFileMissing(): void
    {
        $provider = new DisposableDomainProvider($this->tempDir);
        $domains = $provider->getDomains();

        $this->assertArrayHasKey('mailinator.com', $domains);
    }

    private function deleteDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . '/' . $item;

            if (is_dir($path)) {
                $this->deleteDir($path);
            } else {
                unlink($path);
            }
        }

        rmdir($dir);
    }
}
