<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use Closure;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityEquipmentMap;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityImportReport;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityImportStatus;
use Runalyze\Bundle\CoreBundle\Component\Activity\MaxZoneHR;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\ConfRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Repository\UserRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;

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
     * @param (Closure(string): void)|null $progress
     */
    public function import(Account $user, array $files, ?string $sport = null, ?Closure $progress = null): ActivityImportReport
    {
        $report = new ActivityImportReport($progress);

        $equipment = new ActivityEquipmentMap($user, $report);
        $importResult = $this->fileImporter->importFiles($files);
        $importResult->completeAndFilterResults($this->activityDataContainerFilter);

        $defaultLocation = $this->configurationManager
            ->getList($user)
            ->getActivityForm()
            ->getDefaultLocationForWeatherForecast();

        $maxZoneHR = new MaxZoneHR($user, $this->confRepository);

        foreach ($importResult as $result) {
            $status = $result->getNumberOfActivities() > 0 ? ActivityImportStatus::Imported : ActivityImportStatus::Failed;

            foreach ($result->getContainers() as $container) {
                if (! empty($sport)) {
                    $container->Metadata->setSportName($sport);
                }

                $activity = $this->activityDataContainerConverter->getActivityFor($container, $user);
                $equipment->apply($activity, $report);
                $context = new ActivityContext($activity, Route: $activity->getRoute());
                $contextAdapter = $this->activityContextAdapterFactory->getAdapterFor($context);
                $report->log('<info>' . $result->getOriginalFileName() . '</info>');

                if ($contextAdapter->isPossibleDuplicate()) {
                    $report->log('<fg=yellow> ... is a duplicate</>');
                    if ($status !== ActivityImportStatus::Failed) {
                        $status = ActivityImportStatus::Duplicate;
                    }

                    continue;
                }

                $contextAdapter->guessWeatherConditions($defaultLocation, $user);
                $contextAdapter->guessRouteDetails();
                $this->trainingRepository->save($activity);
                $report->log('<fg=green> ... successfully imported</>');
                $maxZoneHR->collect($activity, $container);
            }

            // A ZIP may produce several results. A later success cannot undo a failure or duplicate.
            foreach ($result->getSourceFileNames() as $source) {
                $report->record($source, $status);
            }
        }

        $maxZoneHR->storeIfChanged($user, $this->userRepository, $report);

        return $report;
    }
}
