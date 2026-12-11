<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\MessageHandler;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use LogicException;
use PDO;
use Runalyze\Bundle\CoreBundle\Component\Notifications\Message\BackupReadyMessage;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\FilenameHandler;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonBackup;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\SqlBackup;
use Runalyze\Bundle\CoreBundle\Entity\Notification;
use Runalyze\Bundle\CoreBundle\Message\BackupGenerationMessage;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Repository\NotificationRepository;
use Runalyze\Bundle\CoreBundle\Services\AccountMailer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[\Symfony\Component\Messenger\Attribute\AsMessageHandler]
class BackupGenerationMessageHandler
{
    private readonly string $dataDirectory;

    public function __construct(
        private readonly AccountRepository $accountRepository,
        private readonly NotificationRepository $notificationRepository,
        private readonly Connection $connection,
        private readonly AccountMailer $accountMailer,
        #[Autowire(param: 'app.data_directory')]
        string $dataDirectory,
        #[Autowire(param: 'app.database_prefix')]
        private readonly string $databasePrefix,
        #[Autowire(param: 'RUNALYZE_VERSION')]
        private readonly string $runalyzeVersion
    ) {
        $this->dataDirectory = realpath($dataDirectory);
    }

    /**
     * @throws Exception
     * @throws LogicException if the native database connection is not PDO
     */
    public function __invoke(BackupGenerationMessage $message): void
    {
        $account = $this->accountRepository->find($message->getAccountId());

        if ($account === null) {
            return;
        }

        $pdo = $this->connection->getNativeConnection();

        if (! $pdo instanceof PDO) {
            throw new LogicException('Backup generation requires a PDO database connection.');
        }

        $fileHandler = new FilenameHandler($message->getAccountId());
        $fileHandler->setRunalyzeVersion($this->runalyzeVersion);

        if ($message->getExportType() === 'json') {
            $backup = new JsonBackup(
                $this->getPathToBackupFiles() . $fileHandler->generateInternalFilename(FilenameHandler::JSON_FORMAT),
                $message->getAccountId(),
                $pdo,
                $this->databasePrefix,
                $this->runalyzeVersion
            );
        } else {
            $backup = new SqlBackup(
                $this->getPathToBackupFiles() . $fileHandler->generateInternalFilename(FilenameHandler::SQL_FORMAT),
                $message->getAccountId(),
                $pdo,
                $this->databasePrefix,
                $this->runalyzeVersion
            );
        }

        $backup->run();

        $this->notificationRepository->save(
            Notification::createFromMessage(new BackupReadyMessage(), $account)
        );

        $this->accountMailer->sendBackupGeneratedTo($account);

        gc_collect_cycles();
    }

    private function getPathToBackupFiles(): string
    {
        return $this->dataDirectory . '/backup-tool/backup/';
    }
}
