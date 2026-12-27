<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Component\Activity\Export\File\Types;
use App\Component\Notifications\Message\BackupReadyMessage;
use App\Component\Tool\Backup\FilenameHandler;
use App\Component\Tool\Backup\JsonBackup;
use App\Component\Tool\Backup\SqlBackup;
use App\Entity\Notification;
use App\Message\BackupGenerationMessage;
use App\Message\BackupReadyMail;
use App\Repository\AccountRepository;
use App\Repository\NotificationRepository;
use App\Services\Activity\ActivityArchive;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use InvalidArgumentException;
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
        private readonly ClockInterface $clock,
        private readonly ActivityArchive $activityArchive
    ) {
        $this->dataDirectory = realpath($dataDirectory) ?: $dataDirectory;
    }

    /**
     * @throws Exception
     * @throws InvalidArgumentException if the export type is unknown
     */
    public function __invoke(BackupGenerationMessage $message): void
    {
        $account = $this->accountRepository->find($message->getAccountId());

        if ($account === null) {
            return;
        }

        try {
            match ($message->getExportType()) {
                'json' => $this->createBackup(JsonBackup::class, FilenameHandler::JSON_FORMAT, $message->getAccountId()),
                'sql' => $this->createBackup(SqlBackup::class, FilenameHandler::SQL_FORMAT, $message->getAccountId()),
                'tcx' => $this->activityArchive->create($this->path(FilenameHandler::TCX_FORMAT, $message->getAccountId()), $account, Types::TCX),
                'gpx' => $this->activityArchive->create($this->path(FilenameHandler::GPX_FORMAT, $message->getAccountId()), $account, Types::GPX),
                default => throw new InvalidArgumentException('Unknown export type "' . $message->getExportType() . '".'),
            };

            $this->notificationRepository->save(
                Notification::createFromMessage(new BackupReadyMessage(), $account, $this->clock->now()->getTimestamp())
            );

            $this->bus->dispatch(new BackupReadyMail($message->getAccountId()));
        } finally {
            gc_collect_cycles();
        }
    }

    /**
     * @param class-string<JsonBackup|SqlBackup> $backupClass
     */
    private function createBackup(string $backupClass, string $format, int $accountId): void
    {
        new $backupClass($this->path($format, $accountId), $accountId, $this->connection, $this->databasePrefix, $this->runalyzeVersion)->run();
    }

    private function path(string $format, int $accountId): string
    {
        $fileHandler = new FilenameHandler($accountId, $this->clock);
        $fileHandler->setRunalyzeVersion($this->runalyzeVersion);

        return $this->dataDirectory . '/backup-tool/backup/' . $fileHandler->generateInternalFilename($format);
    }
}
