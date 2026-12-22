<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\MessageHandler;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Runalyze\Bundle\CoreBundle\Component\Notifications\Message\BackupReadyMessage;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\FilenameHandler;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonBackup;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\SqlBackup;
use Runalyze\Bundle\CoreBundle\Entity\Notification;
use Runalyze\Bundle\CoreBundle\Message\BackupGenerationMessage;
use Runalyze\Bundle\CoreBundle\Message\BackupReadyMail;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Repository\NotificationRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler]
class BackupGenerationMessageHandler
{
    private readonly string $dataDirectory;

    public function __construct(
        private readonly AccountRepository $accountRepository,
        private readonly NotificationRepository $notificationRepository,
        private readonly Connection $connection,
        private readonly MessageBusInterface $bus,
        #[Autowire(param: 'app.data_directory')]
        string $dataDirectory,
        #[Autowire(param: 'app.database_prefix')]
        private readonly string $databasePrefix,
        #[Autowire(param: 'RUNALYZE_VERSION')]
        private readonly string $runalyzeVersion,
        private readonly ClockInterface $clock
    ) {
        $this->dataDirectory = realpath($dataDirectory) ?: $dataDirectory;
    }

    /**
     * @throws Exception
     */
    public function __invoke(BackupGenerationMessage $message): void
    {
        $account = $this->accountRepository->find($message->getAccountId());

        if ($account === null) {
            return;
        }

        try {
            $fileHandler = new FilenameHandler($message->getAccountId(), $this->clock);
            $fileHandler->setRunalyzeVersion($this->runalyzeVersion);

            if ($message->getExportType() === 'json') {
                $backup = new JsonBackup(
                    $this->getPathToBackupFiles() . $fileHandler->generateInternalFilename(FilenameHandler::JSON_FORMAT),
                    $message->getAccountId(),
                    $this->connection,
                    $this->databasePrefix,
                    $this->runalyzeVersion
                );
            } else {
                $backup = new SqlBackup(
                    $this->getPathToBackupFiles() . $fileHandler->generateInternalFilename(FilenameHandler::SQL_FORMAT),
                    $message->getAccountId(),
                    $this->connection,
                    $this->databasePrefix,
                    $this->runalyzeVersion
                );
            }

            $backup->run();

            $this->notificationRepository->save(
                Notification::createFromMessage(new BackupReadyMessage(), $account, $this->clock->now()->getTimestamp())
            );

            $this->bus->dispatch(new BackupReadyMail($message->getAccountId()));
        } finally {
            gc_collect_cycles();
        }
    }

    private function getPathToBackupFiles(): string
    {
        return $this->dataDirectory . '/backup-tool/backup/';
    }
}
