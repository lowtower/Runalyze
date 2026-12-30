<?php

declare(strict_types=1);

namespace App\Tests\Component\Installation;

use App\Component\Installation\LampConfiguration;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;

final class LampConfigurationTest extends TestCase
{
    private const string PASSWORD = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    public function testRendersConfigurationWithoutChangingOtherSettings(): void
    {
        $template = (string) file_get_contents(dirname(__DIR__, 3) . '/.env.dist');
        $config = (new LampConfiguration())->render($template, 'training.example.org', '11.8.6-MariaDB', self::PASSWORD);
        $values = (new Dotenv())->parse($config);

        $this->assertSame(self::PASSWORD, $values['DATABASE_PASSWORD']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $values['APP_SECRET']);
        $this->assertNotSame(self::PASSWORD, $values['APP_SECRET']);
        $this->assertSame('https://training.example.org', $values['MAIL_LOCALDOMAIN']);
        $this->assertSame('^training\\.example\\.org$', $values['SYMFONY_TRUSTED_HOSTS']);
        $this->assertSame('runalyze@training.example.org', $values['MAIL_SENDER']);
        $this->assertSame('11.8.6-MariaDB', $values['DATABASE_SERVER_VERSION']);
        $this->assertSame('false', $values['USER_CAN_REGISTER']);
    }

    #[DataProvider('invalidConfigurations')]
    public function testRejectsInvalidConfiguration(string $template, string $host, string $version, string $password): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new LampConfiguration())->render($template, $host, $version, $password);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function invalidConfigurations(): iterable
    {
        $template = (string) file_get_contents(dirname(__DIR__, 3) . '/.env.dist');
        yield 'duplicate key' => [$template . "\nAPP_SECRET=\n", 'training.example.org', '11.8.6-MariaDB', self::PASSWORD];
        yield 'missing key' => [str_replace('APP_SECRET=', 'OTHER_SECRET=', $template), 'training.example.org', '11.8.6-MariaDB', self::PASSWORD];
        yield 'invalid host' => [$template, 'bad/host', '11.8.6-MariaDB', self::PASSWORD];
        yield 'invalid version' => [$template, 'training.example.org', '11.9.0', self::PASSWORD];
        yield 'invalid password' => [$template, 'training.example.org', '11.8.6-MariaDB', "bad\nAPP_SECRET=bad"];
    }
}
