<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use Closure;
use Generator;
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

        $configuration = $this->configurationManager
            ->getList($user)
            ->getActivityForm();
        $defaultLocation = $configuration->getDefaultLocationForWeatherForecast();

        $maxZoneHR = new MaxZoneHR($user, $this->confRepository);

        foreach ($this->results($files, $configuration->isAutomaticPauseDetectionActivated()) as $result) {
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
                $this->trainingRepository->detach($activity);
            }

            // A ZIP may produce several results. A later success cannot undo a failure or duplicate.
            foreach ($result->getSourceFileNames() as $source) {
                $report->record($source, $status);
            }
        }

        $maxZoneHR->storeIfChanged($user, $this->userRepository, $report);

        return $report;
    }

    /**
     * Files are parsed one after the other, because the content of many activities does not fit into memory.
     *
     * @param list<string> $files
     * @return Generator<int, FileImportResult>
     */
    private function results(array $files, bool $detectPauses): Generator
    {
        foreach ($this->groupRelatedFiles($files) as $relatedFiles) {
            $results = $this->fileImporter->importFiles($relatedFiles, $detectPauses);
            $results->completeAndFilterResults($this->activityDataContainerFilter);

            foreach ($results as $result) {
                yield $result;
            }

            // Activities and their data series refer to each other. PHP would keep them for hundreds of files.
            unset($results, $result);
            gc_collect_cycles();
        }
    }

    /**
     * HRM and GPX files with the same name belong to one activity and have to be imported together.
     *
     * @param list<string> $files
     * @return array<string, non-empty-list<string>>
     */
    private function groupRelatedFiles(array $files): array
    {
        $groups = [];

        foreach ($files as $file) {
            $name = str_ends_with($file, '.hrm') || str_ends_with($file, '.gpx') ? substr($file, 0, -4) : $file;
            $groups[$name][] = $file;
        }

        return $groups;
    }
}
