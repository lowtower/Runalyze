<?php

declare(strict_types=1);

namespace App\Command;

use App\Component\Installation\ApplicationInstaller;
use App\Component\Installation\InstallationFailed;
use App\Component\Installation\InstallationPlan;
use App\Component\Installation\InstallationReport;
use App\Console\FirstAdministratorInput;
use App\Console\InstallationOutput;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'runalyze:install', description: 'Install RUNALYZE and create the first administrator.')]
final class InstallCommand extends Command
{
    public function __construct(
        private readonly ApplicationInstaller $installer,
        private readonly FirstAdministratorInput $administratorInput,
        #[Autowire(param: 'app.locale')]
        private readonly string $locale,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        FirstAdministratorInput::configure($this);
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Preview setup without making changes or prompting for credentials.')
            ->addOption('skip', null, InputOption::VALUE_OPTIONAL | InputOption::VALUE_IS_ARRAY, 'Skip check, database, filesystem or admin. Repeat to skip multiple steps.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $skip = $input->getOption('skip');
        if (! is_array($skip) || array_diff($skip, ['check', 'database', 'filesystem', 'admin']) !== []) {
            $output->writeln('<error>Use --skip with check, database, filesystem or admin.</error>');

            return Command::INVALID;
        }

        $database = ! in_array('database', $skip, true);
        $admin = $database && ! in_array('admin', $skip, true);
        $dryRun = $input->getOption('dry-run') === true;
        $credentials = FirstAdministratorInput::hasCredentials($input);
        if (! $admin && $credentials) {
            $output->writeln('<error>Administrator credentials cannot be used when skipping database or admin.</error>');

            return Command::INVALID;
        }

        $account = null;
        if ($admin && (! $dryRun || $credentials)) {
            try {
                $prompt = ! $dryRun && $input->isInteractive() ? new SymfonyStyle($input, $output) : null;
                $account = $this->administratorInput->read($input, $prompt);
            } catch (InvalidArgumentException $exception) {
                $output->writeln('<error>' . $exception->getMessage() . '</error>');

                return Command::INVALID;
            }
        }

        try {
            $plan = $this->installer->plan(
                check: ! in_array('check', $skip, true),
                database: $database,
                admin: $admin,
                filesystem: ! in_array('filesystem', $skip, true),
            );
            if ($plan->report instanceof InstallationReport) {
                InstallationOutput::writeRequirements($output, $plan->report);
            }
            if (! $plan->canInstall()) {
                return Command::FAILURE;
            }
            if ($dryRun) {
                $this->preview($plan, $output);

                return Command::SUCCESS;
            }

            $this->installer->install($plan, $account, $this->locale);
        } catch (InstallationFailed $failure) {
            $output->writeln('<error>' . $failure->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $output->writeln(match (true) {
            $plan->createAdministrator => '<info>RUNALYZE has been successfully installed. The first administrator can sign in.</info>',
            $plan->initializeDatabase => '<info>Database and Messenger transports initialized without an administrator.</info>',
            default => '<info>Selected steps completed. Database setup was skipped.</info>',
        });

        return Command::SUCCESS;
    }

    private function preview(InstallationPlan $plan, OutputInterface $output): void
    {
        $output->writeln('<info>Preview only. No changes were made.</info>');
        if ($plan->initializeDatabase) {
            $output->writeln('  Initialize the database and record the migration history.');
        } elseif ($plan->createAdministrator) {
            $output->writeln('  Resume the pending setup without importing the schema again.');
        }
        if ($plan->setupTransports) {
            $output->writeln('  Set up Messenger transports.');
        }
        if ($plan->copyHtaccess) {
            $output->writeln('  Copy .htaccess.dist to .htaccess.');
        }
        if ($plan->createAdministrator) {
            $output->writeln('  Create the first administrator.');
        }
    }
}
