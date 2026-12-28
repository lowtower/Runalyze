<?php

declare(strict_types=1);

namespace App\Services;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Throwable;

/**
 * Some providers only accept credentials as query parameters. The HTTP client logs every requested URL
 * and repeats it in its exception messages, so credentials and places are removed from all log records here.
 */
final readonly class SensitiveUrlParameterProcessor
{
    private const string PATTERN = '/([?&](?:appid|username|lats?|lon|lngs?|latitude|longitude)=)[^&#\s"\']+/i';

    /**
     * Terrain tiles are named after their south-west corner.
     */
    private const string TILE_PATTERN = '~(?:[NS]\d{2}/)?[NS]\d{2}[EW]\d{3}(?=\.hgt)~';

    #[AsMonologProcessor]
    public function processRecord(LogRecord $record): LogRecord
    {
        return $record->with(
            message: $this->redact($record->message),
            context: array_map($this->redactValue(...), $record->context)
        );
    }

    private function redactValue(mixed $value): mixed
    {
        return match (true) {
            is_string($value) => $this->redact($value),
            is_array($value) => array_map($this->redactValue(...), $value),
            $value instanceof Throwable => $this->redactThrowable($value),
            default => $value,
        };
    }

    /**
     * Exception messages are immutable, so only exceptions that contain sensitive values are replaced by a description.
     */
    private function redactThrowable(Throwable $throwable): Throwable|string
    {
        $descriptions = [];
        $containsSensitiveValues = false;

        for ($current = $throwable; $current instanceof Throwable; $current = $current->getPrevious()) {
            $message = $this->redact($current->getMessage());
            $containsSensitiveValues = $containsSensitiveValues || $message !== $current->getMessage();
            $descriptions[] = sprintf('%s: %s at %s:%d', $current::class, $message, $current->getFile(), $current->getLine());
        }

        return $containsSensitiveValues ? implode(' | previous: ', $descriptions) : $throwable;
    }

    private function redact(string $text): string
    {
        return preg_replace([self::PATTERN, self::TILE_PATTERN], ['$1[redacted]', '[redacted]'], $text) ?? $text;
    }
}
