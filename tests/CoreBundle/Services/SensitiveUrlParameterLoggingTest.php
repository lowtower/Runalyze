<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('requiresKernel')]
final class SensitiveUrlParameterLoggingTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function provideChannels(): iterable
    {
        yield 'HTTP client' => ['http_client'];
        yield 'external services' => ['external_services'];
    }

    #[DataProvider('provideChannels')]
    public function testLogChannelRemovesCredentials(string $channel): void
    {
        self::bootKernel();
        $logger = self::getContainer()->get('monolog.logger.' . $channel);
        $this->assertInstanceOf(Logger::class, $logger);
        $handler = new TestHandler();
        $logger->pushHandler($handler);

        $logger->info('Request: "GET https://example.org/?appid=secret"');

        $this->assertTrue($handler->hasInfo('Request: "GET https://example.org/?appid=[redacted]"'));
    }
}
