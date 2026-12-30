<?php

declare(strict_types=1);

namespace App\Console;

use App\Component\Account\FirstAdministrator;
use App\Entity\Account;
use InvalidArgumentException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;

final readonly class FirstAdministratorInput
{
    public function __construct(
        private FirstAdministrator $firstAdministrator,
        private ClockInterface $clock,
    ) {}

    public static function configure(Command $command): void
    {
        $command->addOption('username', null, InputOption::VALUE_REQUIRED, 'Username of the first administrator.')
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'Email address of the first administrator.')
            ->addOption('password-file', null, InputOption::VALUE_REQUIRED, 'Private file containing the administrator password.');
    }

    public static function hasCredentials(InputInterface $input): bool
    {
        return $input->getOption('username') !== null || $input->getOption('email') !== null || $input->getOption('password-file') !== null;
    }

    /**
     * @throws InvalidArgumentException if credentials are missing or invalid
     */
    public function read(InputInterface $input, ?SymfonyStyle $prompt = null): Account
    {
        $username = $input->getOption('username') ?? $prompt?->ask('Administrator username');
        $email = $input->getOption('email') ?? $prompt?->ask('Administrator email');
        if (! is_string($username) || ! is_string($email)) {
            throw new InvalidArgumentException('Provide the administrator username, email and password file.');
        }

        $file = $input->getOption('password-file');
        if ($file === null && $prompt instanceof SymfonyStyle) {
            $password = $this->askPassword($prompt, 'Administrator password');
            if ($password !== $this->askPassword($prompt, 'Confirm password')) {
                throw new InvalidArgumentException('Passwords do not match.');
            }
        } else {
            if (! is_string($file) || ! is_file($file) || ! is_readable($file)) {
                throw new InvalidArgumentException('Provide a readable administrator password file.');
            }

            // Include room for CRLF and one extra byte so oversized passwords cannot be truncated to a valid length.
            $password = @file_get_contents($file, false, null, 0, 75);
            if ($password === false) {
                throw new InvalidArgumentException('Could not read the administrator password file.');
            }
            $password = preg_replace('/\r?\n\z/', '', $password) ?? $password;
        }

        $account = new Account($this->clock->now()->getTimestamp())
            ->setUsername(trim($username))
            ->setMail(trim($email))
            ->setPlainPassword($password);
        if (! $this->firstAdministrator->acceptsCredentials($account)) {
            throw new InvalidArgumentException('Invalid administrator username, email or password. Passwords must contain at least 8 characters and at most 72 bytes.');
        }

        return $account;
    }

    private function askPassword(SymfonyStyle $prompt, string $label): string
    {
        $question = new Question($label)->setHidden(true)->setHiddenFallback(false)->setTrimmable(false);

        return (string) $prompt->askQuestion($question);
    }
}
