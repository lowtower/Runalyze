<?php

declare(strict_types=1);

namespace App\Tests\Services;

use App\Services\TermsOfUseStore;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use UnexpectedValueException;

final class TermsOfUseStoreTest extends TestCase
{
    private string $path;

    private Filesystem $filesystem;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $this->path = sys_get_temp_dir() . '/terms-' . bin2hex(random_bytes(8)) . '.json';
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->path);
    }

    public function testMissingFileAndPlainText(): void
    {
        $store = new TermsOfUseStore($this->filesystem, $this->path);
        $this->assertSame([
            'format' => 'text',
            'content' => '',
        ], $store->load());
        $store->save('text', "  Ä & <b>text</b>\nSecond line  ");
        $this->assertSame([
            'format' => 'text',
            'content' => "Ä & <b>text</b>\nSecond line",
        ], new TermsOfUseStore($this->filesystem, $this->path)->load());
    }

    #[TestWith(['{"format":"unknown","content":"text"}'])]
    #[TestWith(['{"format":"text","content":[]}'])]
    public function testInvalidFileIsNotTreatedAsMissingTerms(string $contents): void
    {
        $this->filesystem->dumpFile($this->path, $contents);
        $this->expectException(UnexpectedValueException::class);
        new TermsOfUseStore($this->filesystem, $this->path)->load();
    }

    public function testHtmlIsSanitizedEvenWhenTheFileWasEditedManually(): void
    {
        $this->filesystem->dumpFile($this->path, '{"format":"html","content":"<p>Text</p><script>alert(1)</script><img src=\"https://example.test/track\">"}');
        $this->assertSame([
            'format' => 'html',
            'content' => '<p>Text</p>',
        ], new TermsOfUseStore($this->filesystem, $this->path)->load());
    }

    public function testOversizedInputIsRejected(): void
    {
        $store = new TermsOfUseStore($this->filesystem, $this->path);
        $this->expectException(UnexpectedValueException::class);
        $store->save('text', str_repeat('a', TermsOfUseStore::MAX_LENGTH + 1));
    }
}
