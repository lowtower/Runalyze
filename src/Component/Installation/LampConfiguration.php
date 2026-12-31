<?php

declare(strict_types=1);

namespace App\Component\Installation;

use InvalidArgumentException;
use SensitiveParameter;

final class LampConfiguration
{
    /**
     * @throws InvalidArgumentException if the settings or template are invalid
     */
    public function render(string $template, string $host, string $databaseVersion, #[SensitiveParameter] string $databasePassword): string
    {
        $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';
        if (strlen($host) > 253 || ! preg_match('/^' . $label . '(?:\.' . $label . ')+$/D', $host)) {
            throw new InvalidArgumentException('Invalid host name. Use lowercase DNS labels.');
        }
        if (! preg_match('/^11\.8\.[0-9]+-MariaDB$/D', $databaseVersion)) {
            throw new InvalidArgumentException('Expected MariaDB 11.8.');
        }
        if (! preg_match('/^[a-f0-9]{64}$/D', $databasePassword)) {
            throw new InvalidArgumentException('Invalid generated database password.');
        }

        $settings = [
            'APP_SECRET' => bin2hex(random_bytes(32)),
            'DATABASE_PASSWORD' => $databasePassword,
            'DATABASE_SERVER_VERSION' => $databaseVersion,
            'MAIL_LOCALDOMAIN' => 'https://' . $host,
            'MAIL_SENDER' => 'runalyze@' . $host,
            'SYMFONY_TRUSTED_HOSTS' => "'^" . str_replace('.', '\\.', $host) . "$'",
        ];
        foreach ($settings as $key => $value) {
            $pattern = '/^' . $key . '=.*$/m';
            if (preg_match_all($pattern, $template) !== 1) {
                throw new InvalidArgumentException($key . ' must appear exactly once in .env.dist.');
            }
            $template = (string) preg_replace_callback($pattern, static fn (): string => $key . '=' . $value, $template);
        }

        return $template;
    }
}
