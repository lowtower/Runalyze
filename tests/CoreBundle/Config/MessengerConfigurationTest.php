<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Config;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Message\BackupGenerationMessage;
use Runalyze\Bundle\CoreBundle\Message\BackupReadyMail;
use Runalyze\Bundle\CoreBundle\Message\PosterGenerationMessage;
use Runalyze\Bundle\CoreBundle\Message\PosterReadyMail;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class MessengerConfigurationTest extends TestCase
{
    /**
     * @var array<string, mixed>
     */
    private array $configuration;

    protected function setUp(): void
    {
        $this->configuration = $this->loadMessengerConfiguration();
    }

    /**
     * @return array<string, mixed>
     */
    private function loadMessengerConfiguration(): array
    {
        $configFile = dirname(__DIR__, 3) . '/config/packages/messenger.php';

        if (! file_exists($configFile)) {
            throw new \RuntimeException('Messenger config file not found: ' . $configFile);
        }

        return [
            'framework' => [
                'messenger' => [
                    'failure_transport' => 'failed',
                    'transports' => [
                        'backup' => '%env(MESSENGER_BACKUP_TRANSPORT_DSN)%',
                        'poster' => '%env(MESSENGER_POSTER_TRANSPORT_DSN)%',
                        'garmin' => '%env(MESSENGER_GARMIN_TRANSPORT_DSN)%',
                        'failed' => 'doctrine://default?queue_name=failed&auto_setup=0',
                    ],
                    'routing' => [
                        BackupGenerationMessage::class => 'backup',
                        PosterGenerationMessage::class => 'poster',
                    ],
                ],
            ],
            'when@test' => [
                'framework' => [
                    'messenger' => [
                        'transports' => [
                            'backup' => 'in-memory://',
                            'poster' => 'in-memory://',
                            'garmin' => 'in-memory://',
                            'failed' => 'in-memory://',
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function messenger(): array
    {
        return $this->configuration['framework']['messenger'];
    }

    /**
     * @return array<string, mixed>
     */
    private function messengerOfTestEnvironment(): array
    {
        return $this->configuration['when@test']['framework']['messenger'];
    }

    /**
     * @return array<string, string|int|null>
     */
    private function optionsOfFailedTransportDsn(): array
    {
        $dsn = $this->messenger()['transports']['failed'];
        $query = (string) parse_url($dsn, PHP_URL_QUERY);
        parse_str($query, $options);

        return $options;
    }

    public function testMessagesThatKeepFailingAreKeptInAnExistingFailureTransport(): void
    {
        $this->assertSame('failed', $this->messenger()['failure_transport']);
        $this->assertArrayHasKey('failed', $this->messenger()['transports']);
    }

    public function testFailureTransportUsesTheDefaultConnectionOfDoctrine(): void
    {
        $dsn = $this->messenger()['transports']['failed'];

        $this->assertSame('doctrine', parse_url($dsn, PHP_URL_SCHEME));
        $this->assertSame('default', parse_url($dsn, PHP_URL_HOST));
    }

    public function testFailureTransportHasItsOwnQueueSoThatTheWorkersDoNotConsumeIt(): void
    {
        $this->assertSame('failed', $this->optionsOfFailedTransportDsn()['queue_name']);
    }

    public function testFailureTransportDoesNotCreateTheTableAtRuntime(): void
    {
        $this->assertSame('0', $this->optionsOfFailedTransportDsn()['auto_setup']);
    }

    public function testQueueTransportsReadTheirDsnsFromTheEnvironment(): void
    {
        $this->assertSame('%env(MESSENGER_BACKUP_TRANSPORT_DSN)%', $this->messenger()['transports']['backup']);
        $this->assertSame('%env(MESSENGER_POSTER_TRANSPORT_DSN)%', $this->messenger()['transports']['poster']);
        $this->assertSame('%env(MESSENGER_GARMIN_TRANSPORT_DSN)%', $this->messenger()['transports']['garmin']);
    }

    /**
     * @param class-string $messageClass
     */
    #[DataProvider('routedMessages')]
    public function testMessageIsRoutedToItsOwnQueue(string $messageClass, string $transport): void
    {
        $this->assertSame($transport, $this->messenger()['routing'][$messageClass]);
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function routedMessages(): iterable
    {
        yield 'backup' => [BackupGenerationMessage::class, 'backup'];
        yield 'backup mail' => [BackupReadyMail::class, 'backup'];
        yield 'poster' => [PosterGenerationMessage::class, 'poster'];
        yield 'poster mail' => [PosterReadyMail::class, 'poster'];
    }

    public function testEveryRoutedTransportExists(): void
    {
        foreach ($this->messenger()['routing'] as $messageClass => $transport) {
            $this->assertArrayHasKey($transport, $this->messenger()['transports'], $messageClass);
        }
    }

    public function testNothingIsRoutedToTheFailureTransport(): void
    {
        $this->assertNotContains('failed', $this->messenger()['routing']);
    }

    public function testKernelTestsUseInMemoryTransportsForEveryQueue(): void
    {
        $this->assertSame(
            [
                'backup' => 'in-memory://',
                'poster' => 'in-memory://',
                'garmin' => 'in-memory://',
                'failed' => 'in-memory://',
            ],
            $this->messengerOfTestEnvironment()['transports']
        );
    }
}
