<?php

declare(strict_types=1);

use Runalyze\Bundle\CoreBundle\Message\BackupGenerationMessage;
use Runalyze\Bundle\CoreBundle\Message\BackupReadyMail;
use Runalyze\Bundle\CoreBundle\Message\PosterGenerationMessage;
use Runalyze\Bundle\CoreBundle\Message\PosterReadyMail;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    // Queued messages are serialized PHP objects, so only messages signed with the application secret are read.
    $signedTransport = static fn (string $dsn): array => [
        'dsn' => $dsn,
        'sign' => true,
    ];

    $containerConfigurator->extension('framework', [
        'messenger' => [
            'failure_transport' => 'failed',
            'transports' => [
                'backup' => $signedTransport('%env(MESSENGER_BACKUP_TRANSPORT_DSN)%'),
                'poster' => $signedTransport('%env(MESSENGER_POSTER_TRANSPORT_DSN)%'),
                'garmin' => $signedTransport('%env(MESSENGER_GARMIN_TRANSPORT_DSN)%'),
                'failed' => $signedTransport('doctrine://default?queue_name=failed&auto_setup=0'),
            ],
            'routing' => [
                BackupGenerationMessage::class => 'backup',
                BackupReadyMail::class => 'backup',
                PosterGenerationMessage::class => 'poster',
                PosterReadyMail::class => 'poster',
            ],
        ],
    ]);
    if ($containerConfigurator->env() === 'test') {
        $containerConfigurator->extension('framework', [
            'messenger' => [
                'transports' => [
                    'backup' => 'in-memory://?serialize=true',
                    'poster' => 'in-memory://?serialize=true',
                    'garmin' => 'in-memory://?serialize=true',
                    'failed' => 'in-memory://?serialize=true',
                ],
            ],
        ]);
    }
};
