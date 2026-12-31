<?php

declare(strict_types=1);

namespace App\Tests\Services;

use App\Services\SensitiveUrlParameterProcessor;
use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[Group('default')]
final class SensitiveUrlParameterProcessorTest extends TestCase
{
    /**
     * @param array<string, mixed> $context
     */
    private function process(string $message, array $context = []): LogRecord
    {
        return new SensitiveUrlParameterProcessor()->processRecord(
            new LogRecord(new DateTimeImmutable(), 'http_client', Level::Info, $message, $context)
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideMessages(): iterable
    {
        yield 'credential at the end of a quoted URL' => [
            'Request: "GET https://example.org/weather?units=metric&APPID=secret"',
            'Request: "GET https://example.org/weather?units=metric&APPID=[redacted]"',
        ];
        yield 'credential in front of other parameters' => [
            'https://example.org/srtm3JSON?username=secret&style=full',
            'https://example.org/srtm3JSON?username=[redacted]&style=full',
        ];
        yield 'coordinates of a place' => [
            'https://example.org/weather?lat=49.44&lon=7.76&units=metric',
            'https://example.org/weather?lat=[redacted]&lon=[redacted]&units=metric',
        ];
        yield 'coordinates with long names' => [
            'https://example.org/weather?latitude=49.44&longitude=-7.76',
            'https://example.org/weather?latitude=[redacted]&longitude=[redacted]',
        ];
        yield 'coordinates of a route' => [
            'https://example.org/srtm3JSON?lats=49.44,49.45&lngs=7.76%2C7.77',
            'https://example.org/srtm3JSON?lats=[redacted]&lngs=[redacted]',
        ];
        yield 'name of a terrain tile' => [
            'https://example.org/skadi/N49/N49E007.hgt.gz',
            'https://example.org/skadi/[redacted].hgt.gz',
        ];
        yield 'path of a stored terrain tile' => [
            'Failed to open file: /data/terrain-tiles/S34W071.hgt',
            'Failed to open file: /data/terrain-tiles/[redacted].hgt',
        ];
        yield 'URL without sensitive values' => [
            'https://example.org/weather?platform=1&language=2',
            'https://example.org/weather?platform=1&language=2',
        ];
        yield 'username outside of a URL' => [
            'Login failed for username=runner',
            'Login failed for username=runner',
        ];
    }

    #[DataProvider('provideMessages')]
    public function testSensitiveValuesAreRemovedFromTheMessage(string $message, string $expected): void
    {
        $this->assertSame($expected, $this->process($message)->message);
    }

    public function testCredentialsAreRemovedFromNestedContextWhileOtherValuesAreKept(): void
    {
        $record = $this->process('Request', [
            'request' => [
                'url' => 'https://example.org/?appid=secret',
                'attempt' => 2,
            ],
        ]);

        $this->assertSame([
            'request' => [
                'url' => 'https://example.org/?appid=[redacted]',
                'attempt' => 2,
            ],
        ], $record->context);
    }

    public function testExceptionContainingCredentialsIsReplacedByDescription(): void
    {
        $previous = new RuntimeException('HTTP 401 returned for "https://example.org/?appid=secret".');
        $description = $this->process('Request failed', [
            'exception' => new RuntimeException('No weather data', 0, $previous),
        ])->context['exception'];

        $this->assertIsString($description);
        $this->assertStringNotContainsString('secret', $description);
        $this->assertStringContainsString(RuntimeException::class . ': No weather data at ' . __FILE__, $description);
        $this->assertStringContainsString('HTTP 401 returned for "https://example.org/?appid=[redacted]".', $description);
    }

    public function testExceptionWithoutCredentialsIsKept(): void
    {
        $exception = new RuntimeException('Connection refused');

        $this->assertSame($exception, $this->process('Request failed', [
            'exception' => $exception,
        ])->context['exception']);
    }
}
