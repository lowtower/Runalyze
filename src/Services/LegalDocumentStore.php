<?php

declare(strict_types=1);

namespace App\Services;

use App\Component\Legal\LegalDocument;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\Lock\LockFactory;
use UnexpectedValueException;

final readonly class LegalDocumentStore
{
    public const int MAX_LENGTH = 20000;

    /**
     * @param array<string, array{name: string, locale: string}> $locales
     */
    public function __construct(
        private Filesystem $filesystem,
        private LockFactory $lockFactory,
        #[Autowire(param: 'app.terms_of_use_path')]
        private string $termsPath,
        #[Autowire(param: 'app.privacy_policy_path')]
        private string $privacyPath,
        #[Autowire(param: 'app.locale')]
        private string $defaultLocale,
        #[Autowire(param: 'locales')]
        private array $locales,
    ) {}

    /**
     * @return array<string, string>
     */
    public function languages(): array
    {
        return array_map(static fn (array $locale): string => $locale['name'], $this->locales);
    }

    /**
     * Return the exact language for editing, without fallback.
     * @return array{format: string, content: string}
     */
    public function load(LegalDocument $document, string $language): array
    {
        $this->requireLanguage($language);
        $catalog = $this->readCatalog($document);
        if (! isset($catalog[$language])) {
            return [
                'format' => 'text',
                'content' => '',
            ];
        }
        $entry = $catalog[$language];

        return $this->normalize($entry['format'], $entry['content']);
    }

    /**
     * Fall back to the instance language, then English, then another published language.
     * @return array{language: string, format: string, content: string}
     */
    public function resolve(LegalDocument $document, string $language): array
    {
        $catalog = $this->readCatalog($document);
        $preferred = isset($this->locales[$language]) ? $language : $this->defaultLanguage();
        foreach (array_unique([$preferred, $this->defaultLanguage(), 'en', ...array_keys($this->locales)]) as $candidate) {
            if (! isset($catalog[$candidate])) {
                continue;
            }
            $entry = $this->normalize($catalog[$candidate]['format'], $catalog[$candidate]['content']);
            if ($entry['content'] !== '') {
                return [
                    'language' => $candidate,
                    ...$entry,
                ];
            }
        }

        return [
            'language' => $preferred,
            'format' => 'text',
            'content' => '',
        ];
    }

    public function save(LegalDocument $document, string $language, string $format, string $content): void
    {
        $this->requireLanguage($language);
        $entry = $this->normalize($format, $content);
        if (mb_strlen($entry['content']) > self::MAX_LENGTH) {
            throw new UnexpectedValueException('The sanitized document exceeds the length limit.');
        }
        $path = $this->path($document);
        $lock = $this->lockFactory->createLock('runalyze-legal-document-' . hash('sha256', $path));
        $lock->acquire(true);
        try {
            $catalog = $this->readCatalog($document);
            $catalog[$language] = $entry;
            ksort($catalog);
            $this->filesystem->dumpFile($path, json_encode($catalog, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");
        } finally {
            $lock->release();
        }
    }

    private function requireLanguage(string $language): void
    {
        if (! isset($this->locales[$language])) {
            throw new UnexpectedValueException('Unsupported legal document language.');
        }
    }

    private function defaultLanguage(): string
    {
        return isset($this->locales[$this->defaultLocale]) ? $this->defaultLocale : 'en';
    }

    private function path(LegalDocument $document): string
    {
        return $document === LegalDocument::Terms ? $this->termsPath : $this->privacyPath;
    }

    /**
     * @return array<string, array{format: string, content: string}>
     */
    private function readCatalog(LegalDocument $document): array
    {
        $path = $this->path($document);
        if (! is_file($path)) {
            return [];
        }
        $data = json_decode($this->filesystem->readFile($path), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($data)) {
            throw new UnexpectedValueException('Invalid legal document file.');
        }
        // The previous terms editor stored one document without a language key.
        if (array_key_exists('format', $data) || array_key_exists('content', $data)) {
            return [
                $this->defaultLanguage() => $this->readEntry($data),
            ];
        }
        $catalog = [];
        foreach ($data as $language => $entry) {
            if (! is_string($language)) {
                throw new UnexpectedValueException('Invalid legal document language.');
            }
            $catalog[$language] = $this->readEntry($entry);
        }

        return $catalog;
    }

    /**
     * @return array{format: string, content: string}
     */
    private function readEntry(mixed $entry): array
    {
        if (! is_array($entry) || ! is_string($entry['format'] ?? null) || ! is_string($entry['content'] ?? null)) {
            throw new UnexpectedValueException('Invalid legal document entry.');
        }

        return [
            'format' => $entry['format'],
            'content' => $entry['content'],
        ];
    }

    /**
     * @return array{format: string, content: string}
     */
    private function normalize(string $format, string $content): array
    {
        if (! in_array($format, ['text', 'html'], true) || mb_strlen($content) > self::MAX_LENGTH) {
            throw new UnexpectedValueException('Invalid legal document format or length.');
        }
        if ($format === 'html') {
            $config = new HtmlSanitizerConfig()
                ->withMaxInputLength(-1)
                ->defaultAction(HtmlSanitizerAction::Block)
                ->allowLinkSchemes(['http', 'https', 'mailto']);
            foreach (['script', 'style', 'svg', 'math', 'iframe', 'object', 'embed', 'template', 'audio', 'video', 'img', 'form', 'input', 'button', 'select', 'textarea'] as $element) {
                $config = $config->dropElement($element);
            }
            foreach (['div', 'span', 'p', 'br', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'em', 'b', 'i', 'u', 'ul', 'ol', 'li', 'blockquote', 'hr', 'pre', 'code', 'dl', 'dt', 'dd', 'table', 'thead', 'tbody', 'tr', 'th', 'td'] as $element) {
                $config = $config->allowElement($element);
            }
            $content = new HtmlSanitizer($config->allowElement('a', ['href']))->sanitize($content);
        }

        return [
            'format' => $format,
            'content' => trim($content),
        ];
    }
}
