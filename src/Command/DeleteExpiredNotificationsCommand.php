<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\NotificationRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

final readonly class DeleteExpiredNotificationsCommand
{
    public function __construct(
        private NotificationRepository $notificationRepository,
    ) {}

    #[AsCommand(name: 'runalyze:notifications:clear', description: 'Delete all expired notifications')]
    public function __invoke(OutputInterface $output): int
    {
        $numRemoved = $this->notificationRepository->removeExpiredNotifications();

        $output->writeln(sprintf('<info>%u notifications have been removed.</info>', $numRemoved));
        $output->writeln('');

        return Command::SUCCESS;
    }
}
