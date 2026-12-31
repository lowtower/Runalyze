<?php

declare(strict_types=1);

namespace App\Component\Installation;

use App\Component\Account\FirstAdministrator;
use App\Console\ConsoleCommandRunner;
use App\Entity\Account;
use SensitiveParameter;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

final readonly class ApplicationInstaller
{
    public function __construct(
        private InstallationRequirements $requirements,
        private DatabaseInitializer $database,
        private FirstAdministrator $firstAdministrator,
        private InstallationFiles $files,
        private ConsoleCommandRunner $commandRunner,
    ) {}

    /**
     * @throws InstallationFailed if a skipped check would hide an existing schema
     */
    public function plan(bool $check = true, bool $database = true, bool $admin = true, bool $filesystem = true): InstallationPlan
    {
        $createAdmin = $database && $admin;
        $initialize = $database && (! $createAdmin || ! $this->firstAdministrator->isPending());

        if (! $check && $initialize && ! $this->requirements->hasUnusedPrefix()) {
            throw new InstallationFailed('A table or view already uses this prefix.');
        }

        return new InstallationPlan(
            $check ? $this->requirements->check($initialize) : null,
            $initialize,
            $database,
            $createAdmin,
            $filesystem && $this->files->canAddHtaccess(),
        );
    }

    /**
     * @throws InstallationFailed if the installation cannot be completed
     */
    public function install(InstallationPlan $plan, #[SensitiveParameter] ?Account $account, string $locale): void
    {
        if (! $plan->canInstall()) {
            throw new InstallationFailed('Check the installation requirements before retrying.');
        }

        if ($plan->createAdministrator && (! $account instanceof Account || ! $this->firstAdministrator->acceptsCredentials($account))) {
            throw new InstallationFailed('Invalid administrator credentials.');
        }

        if ($plan->initializeDatabase) {
            $this->database->initialize($plan->createAdministrator);
        }

        if ($plan->setupTransports) {
            $result = $this->commandRunner->run(new ArrayInput([
                'command' => 'messenger:setup-transports',
            ]), new NullOutput());
            if ($result !== Command::SUCCESS) {
                throw new InstallationFailed('Could not set up Messenger transports.');
            }
        }

        if ($plan->copyHtaccess) {
            $this->files->installHtaccess();
        }

        if ($plan->createAdministrator && $account instanceof Account && ! $this->firstAdministrator->create($account, $locale)) {
            throw new InstallationFailed('First administrator setup is no longer pending.');
        }
    }
}
