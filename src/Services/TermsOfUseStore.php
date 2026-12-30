<?php

declare(strict_types=1);

namespace App\Services;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use UnexpectedValueException;

final readonly class TermsOfUseStore
{
    public const int MAX_LENGTH = 20000;

    public function __construct(
        private Filesystem $filesystem,
        #[Autowire(param: 'app.terms_of_use_path')]
        private string $path,
    ) {}

    /**
     * @return array{format: string, content: string}
     */
    public function load(): array
    {
        if (! is_file($this->path)) {
            return [
                'format' => 'text',
                'content' => '',
            ];
        }

        $terms = json_decode($this->filesystem->readFile($this->path), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($terms) || ! is_string($terms['format'] ?? null) || ! is_string($terms['content'] ?? null)) {
            throw new UnexpectedValueException('Invalid terms of use file.');
        }

        return $this->normalize($terms['format'], $terms['content']);
    }

    public function save(string $format, string $content): void
    {
        $terms = $this->normalize($format, $content);
        if (mb_strlen($terms['content']) > self::MAX_LENGTH) {
            throw new UnexpectedValueException('The sanitized terms of use exceed the length limit.');
        }
        $this->filesystem->dumpFile($this->path, json_encode($terms, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");
    }

    /**
     * @return array{format: string, content: string}
     */
    private function normalize(string $format, string $content): array
    {
        if (! in_array($format, ['text', 'html'], true) || mb_strlen($content) > self::MAX_LENGTH) {
            throw new UnexpectedValueException('Invalid terms of use format or length.');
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
