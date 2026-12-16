<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Command;

use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

final readonly class CleanupRegistrationsCommand
{
    public function __construct(
        private AccountRepository $accountRepository,
    ) {}

    #[AsCommand(name: 'runalyze:cleanup:registrations', description: 'Delete not activated account (default: older than 7 days).')]
    public function __invoke(
        OutputInterface $output,
        #[Argument(description: 'min. age of not activated accounts')]
        ?string $days = null,
    ): int {
        $days = filter_var(ltrim($days ?: '7', '0'), FILTER_VALIDATE_INT, [
            'options' => [
                'min_range' => 1,
                'max_range' => intdiv(PHP_INT_MAX, 86400),
            ],
        ]);

        if ($days === false) {
            $output->writeln('<error>Days must be a positive integer.</error>');

            return Command::INVALID;
        }

        $output->writeln('<info>Delete all not activated accounts older than ' . $days . ' days</info>');
        $output->writeln('');

        $delete = $this->accountRepository->deleteNotActivatedAccounts($days);
        $output->writeln('<info>' . count($delete) . ' deleted accounts</info>');
        $output->writeln('');

        return Command::SUCCESS;
    }
}
