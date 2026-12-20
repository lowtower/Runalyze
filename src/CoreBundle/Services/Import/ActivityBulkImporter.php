<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use Runalyze\Bundle\CoreBundle\Command\MaxZoneHR;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityEquipmentMap;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityImportStatus;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\ConfRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Repository\UserRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;

class ActivityBulkImporter
{
    public function __construct(
        private readonly TrainingRepository $trainingRepository,
        private readonly ConfRepository $confRepository,
        private readonly UserRepository $userRepository,
        private readonly FileImporter $fileImporter,
        private readonly ActivityDataContainerFilter $activityDataContainerFilter,
        private readonly ActivityDataContainerToActivityContextConverter $activityDataContainerConverter,
        private readonly ActivityContextAdapterFactory $activityContextAdapterFactory,
        private readonly ConfigurationManager $configurationManager
    ) {}

    /**
     * @param list<string> $files Staged files consumed by the importer.
     *
     * @return array<string, ActivityImportStatus> Status keyed by original staged path.
     */
    public function import(Account $user, array $files, ?string $sport = null, ?OutputInterface $output = null): array
    {
        $output ??= new NullOutput();

        $equipment = new ActivityEquipmentMap($user, $output);
        $importResult = $this->fileImporter->importFiles($files);
        $importResult->completeAndFilterResults($this->activityDataContainerFilter);

        $defaultLocation = $this->configurationManager
            ->getList()
            ->getActivityForm()
            ->getDefaultLocationForWeatherForecast();

        $maxZoneHR = new MaxZoneHR($user, $this->confRepository);

        $statuses = [];
        foreach ($importResult as $result) {
            $status = $result->getNumberOfActivities() > 0 ? ActivityImportStatus::Imported : ActivityImportStatus::Failed;

            foreach ($result->getContainer() as $container) {
                if (! empty($sport)) {
                    $container->Metadata->setSportName($sport);
                }

                $activity = $this->activityDataContainerConverter->getActivityFor($container, $user);
                $equipment->apply($activity, $output);
                $context = new ActivityContext($activity, Route: $activity->getRoute());
                $contextAdapter = $this->activityContextAdapterFactory->getAdapterFor($context);
                $output->writeln('<info>' . $result->getOriginalFileName() . '</info>');

                if ($contextAdapter->isPossibleDuplicate()) {
                    $output->writeln('<fg=yellow> ... is a duplicate</>');
                    if ($status !== ActivityImportStatus::Failed) {
                        $status = ActivityImportStatus::Duplicate;
                    }

                    break;
                }

                $contextAdapter->guessWeatherConditions($defaultLocation, $user);
                $contextAdapter->guessRouteDetails();
                $this->trainingRepository->save($activity);
                $output->writeln('<fg=green> ... successfully imported</>');
                $maxZoneHR->collect($activity, $container);
            }

            // A ZIP may produce several results. A later success cannot undo a failure or duplicate.
            foreach ($result->getSourceFileNames() as $source) {
                if (($statuses[$source] ?? ActivityImportStatus::Imported) === ActivityImportStatus::Imported || $status === ActivityImportStatus::Failed) {
                    $statuses[$source] = $status;
                }
            }
        }

        $maxZoneHR->storeIfChanged($user, $this->userRepository, $output);

        return $statuses;
    }
}
