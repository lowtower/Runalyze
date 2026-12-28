<?php

namespace App\Command;

use App\Component\Activity\ActivityContext;
use App\Entity\Account;
use App\Entity\Training;
use App\Repository\AccountRepository;
use App\Repository\TrainingRepository;
use App\Services\Import\ActivityContextAdapterFactory;
use App\Services\ProviderPause;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Command to update activities with details of a route.
 */
#[AsCommand(name: 'runalyze:activity:bulk-routeval', description: 'Bulk update of trainings route-name evaluation')]
class ActivityBulkRouteNameEvaluationCommand extends Command
{
    public function __construct(
        private readonly AccountRepository $accountRepository,
        #[Autowire(param: 'app.osm_overpass_url')]
        private readonly string $osmOverpassUrl,
        private readonly TrainingRepository $trainingRepository,
        private readonly ActivityContextAdapterFactory $activityContextAdapterFactory,
        private readonly ProviderPause $providerPause,
        private readonly ClockInterface $clock
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('username', InputArgument::REQUIRED, 'username')
            ->addArgument('id', InputArgument::REQUIRED, 'Id of activity')
            ->addOption('nexted', null, InputOption::VALUE_NONE, 'Update next activities')
            ->addOption('override', null, InputOption::VALUE_NONE, 'Override existing route informations');
    }

    protected function getTrainingRepository(): TrainingRepository
    {
        return $this->trainingRepository;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $user = $this->accountRepository->loadUserByUsername($input->getArgument('username'));
        $activityId = filter_var($input->getArgument('id'), FILTER_VALIDATE_INT, [
            'options' => [
                'min_range' => 1,
            ],
        ]);

        if ($activityId === false) {
            $output->writeln('<fg=red>Invalid activity ID</>');

            return Command::FAILURE;
        }

        $nexted = $input->getOption('nexted') ? 1 : 0;
        $override = (bool) $input->getOption('override');

        if (! $user instanceof Account) {
            $output->writeln('<fg=red>Unknown User</>');

            return Command::FAILURE;
        }

        if (empty($this->osmOverpassUrl)) {
            $output->writeln('<fg=red>Set environment variable OSM_OVERPASS_URL</>');

            return Command::FAILURE;
        }

        $output->writeln('Start route-name evaluation with id=' . $activityId . ' and nexted=' . $nexted . ', override=' . $override);

        $exitCode = 0;

        do {
            $activity = $this->processActivity($output, $activityId, $user, $override);

            if (! $activity instanceof Training) {
                $exitCode = 1;
                break;
            }

            if ($nexted === 0) {
                break;
            }

            $activityId = $this->getTrainingRepository()
                ->getIdOfNextActivity($activity);
        } while ($activityId !== null);

        $output->writeln('');
        $output->writeln('Done.');

        return $exitCode;
    }

    protected function processActivity(OutputInterface $output, int $activityId, Account $user, bool $override): ?Training
    {
        $activity = $this->getTrainingRepository()
            ->findForAccount($activityId, $user->requireId());

        if (! $activity instanceof Training) {
            $output->writeln('<fg=red>Activity not found: id=' . $activityId . '</>');

            return null;
        }

        if ($activity->hasRoute()) {
            if (empty($activity->getRouteName()) || $override) {
                if ($this->providerPause->isActive($this->osmOverpassUrl)) {
                    $output->writeln('Overpass is not available, waiting for ' . ProviderPause::SECONDS . ' seconds.');
                    $this->clock->sleep(ProviderPause::SECONDS);
                }

                $context = new ActivityContext($activity, Route: $activity->getRoute());
                $contextAdapter = $this->activityContextAdapterFactory->getAdapterFor($context);

                $updated = $contextAdapter->guessRouteDetails();

                if ($updated) {
                    $this->getTrainingRepository()
                        ->save($activity);

                    $output->writeln('<fg=green>successfully updated id=' . $activityId . ' / ' . $activity->getTitle()
                        . ' / ' . $activity->getRouteName() . '</>');
                } else {
                    $output->writeln('<fg=yellow>skip id=' . $activityId . ' / ' . $activity->getTitle() . '</>');
                }
            } else {
                $output->writeln('<fg=yellow>skip id=' . $activityId . ' / ' . $activity->getTitle() . '</>');
            }
        }

        return $activity;
    }
}
