<?php

declare(strict_types=1);

namespace Runalyze\\Bundle\\CoreBundle\\Command;

use Doctrine\\DBAL\\Connection;
use Runalyze\\Bundle\\CoreBundle\\Component\\Notifications\\Message\\TemplateBasedMessage;
use Runalyze\\Bundle\\CoreBundle\\Entity\\Notification;
use Runalyze\\Bundle\\CoreBundle\\Repository\\AccountRepository;
use Runalyze\\Bundle\\CoreBundle\\Repository\\NotificationRepository;
use Symfony\\Component\\Clock\\ClockInterface;
use Symfony\\Component\\Console\\Attribute\\Argument;
use Symfony\\Component\\Console\\Attribute\\AsCommand;
use Symfony\\Component\\Console\\Attribute\\Option;
use Symfony\\Component\\Console\\Command\\Command;
use Symfony\\Component\\Console\\Input\\InputInterface;
use Symfony\\Component\\Console\\Output\\OutputInterface;
use Symfony\\Component\\Console\\Style\\SymfonyStyle;
use Symfony\\Component\\DependencyInjection\\Attribute\\Autowire;

class CreateNotificationCommand
{
    public function __construct(
        #[Autowire(param: 'app.database_prefix')]
        private readonly string $databasePrefix,
        private readonly Connection $connection,
        private readonly AccountRepository $accountRepository,
        private readonly NotificationRepository $notificationRepository,
        private readonly ClockInterface $clock
    ) {}

    /**
     * @param string[] $lang
     * @param string[] $excludeLang
     * @param string[] $account
     */
    #[AsCommand(name: 'runalyze:notifications:create', description: 'Create global notifications')]
    public function __invoke(
        InputInterface $input,
        OutputInterface $output,
        #[Argument(description: 'Template file')]
        string $template,
        #[Option(description: 'Languages to select accounts')]
        array $lang = [],
        #[Option(description: 'Excluded languages to select accounts')]
        array $excludeLang = [],
        #[Option(description: 'Account ids')]
        array $account = [],
        #[Option(description: 'Lifetime [days]')]
        ?string $lifetime = null,
        #[Option(description: 'Force creation of notifications without prompt')]
        bool $force = false,
        #[Option(description: 'Last action before x (timestamp)')]
        bool|string $lastActionBefore = false,
        #[Option(description: 'Last action after x (timestamp)')]
        bool|string $lastActionAfter = false,
        #[Option(description: 'Registration before x (timestamp)')]
        bool|string $registrationBefore = false,
        #[Option(description: 'Registration after x (timestamp)')]
        bool|string $registrationAfter = false,
    ): int {
        if (! $this->validateInput($template, $lang, $excludeLang, $account, $lifetime, $output)) {
            return Command::FAILURE;
        }

        if (! $force && ! (new SymfonyStyle($input, $output))->confirm('Continue with this action?', false)) {
            return Command::SUCCESS;
        }

        $notification = $this->createNotification($template, $lifetime === null ? null : (int) $lifetime);

        if ($account !== []) {
            $num = $this->insertSingleNotifications($notification, $account);
        } else {
            $num = $this->insertNotificationsWithSubquery(
                $notification,
                $lang,
                $excludeLang,
                $lastActionBefore === false ? null : (int) $lastActionBefore,
                $lastActionAfter === false ? null : (int) $lastActionAfter,
                $registrationBefore === false ? null : (int) $registrationBefore,
                $registrationAfter === false ? null : (int) $registrationAfter,
            );
        }

        $output->writeln(sprintf('<info>%u notifications have been created.</info>', $num));
        $output->writeln('');

        return Command::SUCCESS;
    }

    /**
     * @param string[] $lang
     * @param string[] $excludeLang
     * @param string[] $accountIds
     */
    protected function validateInput(
        string $template,
        array $lang,
        array $excludeLang,
        array $accountIds,
        ?string $lifetime,
        OutputInterface $output
    ): bool {
        return
            $this->checkValidation($this->validateTemplate($template), $output, 'Template must exist in /data/views/notifications/.')
            && $this->checkValidation($this->validateLanguage($lang), $output, 'Language keys must be alphabetic strings.')
            && $this->checkValidation($this->validateLanguage($excludeLang), $output, 'Language keys to exclude must be alphabetic strings.')
            && $this->checkValidation($this->validateAccountIds($accountIds), $output, 'Account IDs must be integers.')
            && $this->checkValidation($this->validateLifetime($lifetime), $output, 'Lifetime must be an integer.')
        ;
    }

    protected function checkValidation(bool $success, OutputInterface $output, string $messageOnError): bool
    {
        if (! $success) {
            $output->writeln(sprintf('<error>Invalid input: %s</error>', $messageOnError));
            $output->writeln('');

            return false;
        }

        return true;
    }

    protected function validateTemplate(string $templateName): bool
    {
        try {
            new TemplateBasedMessage($templateName);
        } catch (\\InvalidArgumentException) {
            return false;
        }

        return true;
    }

    /**
     * @param string[] $lang
     */
    protected function validateLanguage(array $lang): bool
    {
        return array_reduce(
            $lang,
            fn (bool $state, string $value): bool => $state && ctype_alpha($value),
            true
        );
    }

    /**
     * @param string[] $accountIds
     */
    protected function validateAccountIds(array $accountIds): bool
    {
        return array_reduce(
            $accountIds,
            fn (bool $state, string $value): bool => $state && ctype_digit($value),
            true
        );
    }

    protected function validateLifetime(?string $lifetime): bool
    {
        return $lifetime === null || ctype_digit($lifetime);
    }

    protected function createNotification(string $template, ?int $lifetime): Notification
    {
        return Notification::createUnassignedFromMessage(
            new TemplateBasedMessage($template, $lifetime),
            $this->clock->now()->getTimestamp()
        );
    }

    /**
     * @param string[] $accountIds
     */
    protected function insertSingleNotifications(Notification $notification, array $accountIds): int
    {
        $num = 0;

        foreach ($accountIds as $id) {
            $account = $this->accountRepository->find($id);

            if ($account !== null) {
                $accountsNotification = clone $notification;
                $accountsNotification->setAccount($account);

                $this->notificationRepository->save($accountsNotification);
                $num++;
            }
        }

        return $num;
    }

    /**
     * @param string[] $lang
     * @param string[] $excludeLang
     * @return int number of created notifications
     */
    protected function insertNotificationsWithSubquery(
        Notification $notification,
        array $lang,
        array $excludeLang,
        ?int $lastActionBefore,
        ?int $lastActionAfter,
        ?int $registrationBefore,
        ?int $registrationAfter
    ): int {
        $accountWhere = $this->getWhereToFindRelevantAccounts($lang, $excludeLang, $lastActionBefore, $lastActionAfter, $registrationBefore, $registrationAfter);

        return $this->connection
            ->executeStatement(
                'INSERT INTO `' . $this->databasePrefix . 'notification` (`messageType`, `createdAt`, `expirationAt`, `data`, `account_id`) '
                            . 'SELECT ?, ?, ?, ?, `a`.`id` FROM `' . $this->databasePrefix . 'account` AS `a` WHERE ' . $accountWhere,
                [
                    $notification->getMessageType(),
                    $notification->getCreatedAt(),
                    $notification->getExpirationAt(),
                    $notification->getData(),
                ]
            );
    }

    /**
     * @param string[] $lang
     * @param string[] $excludeLang
     */
    protected function getWhereToFindRelevantAccounts(
        array $lang,
        array $excludeLang,
        ?int $lastActionBefore,
        ?int $lastActionAfter,
        ?int $registrationBefore,
        ?int $registrationAfter
    ): string {
        $whereCondition = [];
        $exclude = false;

        if ($lastActionAfter) {
            $whereCondition[] = '`a`.`lastaction` > ' . $lastActionAfter;
        }

        if ($lastActionBefore) {
            $whereCondition[] = '`a`.`lastaction` < ' . $lastActionBefore;
        }

        if ($registrationAfter) {
            $whereCondition[] = '`a`.`registerdate` > ' . $registrationAfter;
        }

        if ($registrationBefore) {
            $whereCondition[] = '`a`.`registerdate` < ' . $registrationBefore;
        }

        if ($excludeLang !== []) {
            $exclude = true;
            $lang = $excludeLang;
        }

        if ($lang !== []) {
            $whereCondition[] = '`a`.`language` ' . ($exclude ? 'NOT' : '') . ' IN ("' . implode('", "', $lang) . '")';
        }

        if ($whereCondition !== []) {
            return implode(' AND ', $whereCondition);
        }

        return '1';
    }
}
