<?php

declare(strict_types=1);

namespace App\Tests\Services;

use App\Component\Legal\LegalDocument;
use App\Services\LegalDocumentStore;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use UnexpectedValueException;

final class LegalDocumentStoreTest extends TestCase
{
    private string $termsPath;

    private string $privacyPath;

    private Filesystem $filesystem;

    private LegalDocumentStore $store;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $this->termsPath = sys_get_temp_dir() . '/terms-' . bin2hex(random_bytes(8)) . '.json';
        $this->privacyPath = sys_get_temp_dir() . '/privacy-' . bin2hex(random_bytes(8)) . '.json';
        $this->store = new LegalDocumentStore($this->filesystem, new LockFactory(new InMemoryStore()), $this->termsPath, $this->privacyPath, 'en', [
            'en' => [
                'name' => 'English',
                'locale' => 'en_US',
            ],
            'de' => [
                'name' => 'Deutsch',
                'locale' => 'de_DE',
            ],
            'fr' => [
                'name' => 'Français',
                'locale' => 'fr_FR',
            ],
        ]);
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove([$this->termsPath, $this->privacyPath]);
    }

    public function testMissingDocumentsAndSeparateLocalizedContent(): void
    {
        $this->assertSame('', $this->store->load(LegalDocument::Terms, 'en')['content']);
        $this->assertSame('', $this->store->resolve(LegalDocument::Privacy, 'fr')['content']);
        $this->store->save(LegalDocument::Terms, 'en', 'text', ' English terms ');
        $this->store->save(LegalDocument::Terms, 'de', 'text', " Ä & <b>text</b>\nSecond line ");
        $this->store->save(LegalDocument::Privacy, 'de', 'text', 'Datenschutzerklärung');
        $this->assertSame('English terms', $this->store->load(LegalDocument::Terms, 'en')['content']);
        $this->assertSame("Ä & <b>text</b>\nSecond line", $this->store->load(LegalDocument::Terms, 'de')['content']);
        $this->assertSame('Datenschutzerklärung', $this->store->load(LegalDocument::Privacy, 'de')['content']);
        $this->assertSame('', $this->store->load(LegalDocument::Privacy, 'en')['content']);
        $this->assertSame('de', $this->store->resolve(LegalDocument::Terms, 'de')['language']);
        $this->assertSame('en', $this->store->resolve(LegalDocument::Terms, 'fr')['language']);
        $this->assertSame('de', $this->store->resolve(LegalDocument::Privacy, 'fr')['language']);
        $this->assertSame('en', $this->store->resolve(LegalDocument::Terms, 'xx')['language']);
        $this->store->save(LegalDocument::Terms, 'en', 'text', '');
        $this->assertSame('de', $this->store->resolve(LegalDocument::Terms, 'en')['language']);
        $this->assertSame('English', $this->store->languages()['en']);
    }

    public function testLegacyTermsAreKeptWhenAnotherLanguageIsAdded(): void
    {
        $this->filesystem->dumpFile($this->termsPath, '{"format":"text","content":"Legacy terms"}');
        $this->assertSame('Legacy terms', $this->store->resolve(LegalDocument::Terms, 'de')['content']);
        $this->store->save(LegalDocument::Terms, 'de', 'text', 'Neue Bedingungen');
        $this->assertSame('Legacy terms', $this->store->load(LegalDocument::Terms, 'en')['content']);
        $this->assertSame('Neue Bedingungen', $this->store->load(LegalDocument::Terms, 'de')['content']);
    }

    #[TestWith(['{"format":"unknown","content":"text"}'])]
    #[TestWith(['{"format":"text","content":[]}'])]
    #[TestWith(['{"de":{"format":"text","content":[]}}'])]
    #[TestWith(['null'])]
    #[TestWith(['[{"format":"text","content":"Invalid language key"}]'])]
    public function testInvalidFileIsNotTreatedAsMissingTerms(string $contents): void
    {
        $this->filesystem->dumpFile($this->termsPath, $contents);
        $this->expectException(UnexpectedValueException::class);
        $this->store->resolve(LegalDocument::Terms, 'de');
    }

    public function testHtmlIsSanitizedEvenWhenTheFileWasEditedManually(): void
    {
        $this->filesystem->dumpFile($this->privacyPath, '{"de":{"format":"html","content":"<p>Text</p><script>alert(1)</script><img src=\"https://example.test/track\">"}}');
        $this->assertSame('<p>Text</p>', $this->store->load(LegalDocument::Privacy, 'de')['content']);
    }

    public function testOversizedInputIsRejected(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->store->save(LegalDocument::Terms, 'en', 'text', str_repeat('a', LegalDocumentStore::MAX_LENGTH + 1));
    }

    public function testUnknownInstanceLocaleFallsBackToEnglish(): void
    {
        $store = new LegalDocumentStore($this->filesystem, new LockFactory(new InMemoryStore()), $this->termsPath, $this->privacyPath, 'xx', [
            'en' => [
                'name' => 'English',
                'locale' => 'en_US',
            ],
        ]);
        $store->save(LegalDocument::Terms, 'en', 'text', 'Terms');
        $this->assertSame('en', $store->resolve(LegalDocument::Terms, 'xx')['language']);
    }

    public function testUnsupportedLanguageIsRejected(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->store->save(LegalDocument::Privacy, 'xx', 'text', 'Not supported');
    }
}
