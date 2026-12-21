<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Config;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Message\BackupGenerationMessage;
use Runalyze\Bundle\CoreBundle\Message\BackupReadyMail;
use Runalyze\Bundle\CoreBundle\Message\PosterGenerationMessage;
use Runalyze\Bundle\CoreBundle\Message\PosterReadyMail;
use Symfony\Bundle\FrameworkBundle\DependencyInjection\FrameworkExtension;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class MessengerConfigurationTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function messenger(string $environment = 'prod'): array
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new FrameworkExtension());
        $loader = new PhpFileLoader(
            $container,
            new FileLocator(dirname(__DIR__, 3) . '/config/packages'),
            $environment
        );
        $loader->load('messenger.php');

        $framework = array_replace_recursive([], ...$container->getExtensionConfig('framework'));

        return $framework['messenger'];
    }

    /**
     * @return array<int|string, array<mixed>|string>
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
            $this->messenger('test')['transports']
        );
    }
}
