<?php

namespace App\Component\Tool\Poster;

use App\Component\Activity\Data\RouteSeries;
use App\Component\Activity\Data\RouteSeriesLoop;
use App\Entity\Account;
use App\Entity\Sport;
use App\Repository\RaceresultRepository;
use App\Repository\TrainingRepository;
use JsonException;
use LogicException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

class GenerateJsonData
{
    protected ?string $Directory = null;

    public function __construct(
        protected TrainingRepository $TrainingRepository,
        protected RaceresultRepository $RaceresultRepository,
        #[Autowire(param: 'kernel.project_dir')]
        protected string $projectDir
    ) {}

    /**
     * @throws LogicException if no JSON workspace has been created
     */
    public function getPathToJsonFiles(): string
    {
        if ($this->Directory === null) {
            throw new LogicException('No poster JSON workspace is active.');
        }

        return $this->projectDir . '/var/tmp/' . $this->Directory;
    }

    /**
     * @throws JsonException if an activity cannot be encoded
     */
    public function createJsonFilesFor(Account $account, Sport $sport, int $year): void
    {
        $this->deleteGeneratedFiles();
        $this->Directory = bin2hex(random_bytes(16));

        $filesystem = new Filesystem();
        $filesystem->mkdir($this->getPathToJsonFiles(), 0755);

        foreach ($this->TrainingRepository->iteratePosterActivities($account, $sport, $year) as $data) {
            $json = [
                'start' => gmdate('Y-m-d H:i:s', $data['time']),
                'end' => gmdate('Y-m-d H:i:s', $data['time'] + (int) $data['s']),
                'length' => 1000.0 * (float) $data['distance'],
                'segments' => $this->getSegmentsFor($data['geohashes'] ?? '', $data['distance']),
            ];
            $filesystem->dumpFile($this->getPathToJsonFiles() . '/' . gmdate('Y-m-d-His', $data['time']) . '.json', json_encode($json, JSON_THROW_ON_ERROR));
        }

        $this->listSpecialFiles($account, $sport, $year);
    }

    /**
     * @return list<list<array{lat: float, lng: float}>>
     */
    protected function getSegmentsFor(string $geohashLine, float $distance): array
    {
        if ($geohashLine === '') {
            return [[]];
        }

        $loop = new RouteSeriesLoop(new RouteSeries([
            RouteSeries::GEOHASHES => $geohashLine,
        ]));
        $loop->setStepSize(5);

        $pauseLimit = 50 * 5 * $distance / $loop->num();
        $segments = [];
        $segment = [];

        while ($loop->nextStep()) {
            if ($loop->geohash() !== '7zzzzzzzzzzz') {
                if ($segment !== [] && $loop->calculatedStepDistance() > $pauseLimit) {
                    $segments[] = $segment;
                    $segment = [];
                }

                $coordinate = $loop->coordinate();
                $segment[] = [
                    'lat' => (float) $coordinate->getLatitude(),
                    'lng' => (float) $coordinate->getLongitude(),
                ];
            }
        }

        $segments[] = $segment;

        return $segments;
    }

    protected function listSpecialFiles(Account $account, Sport $sport, int $year): void
    {
        $races = $this->RaceresultRepository->findForSportAndYear($account, $sport, $year);

        if ($races !== []) {
            $argument = '';

            foreach ($races as $race) {
                $argument .= ' --special ' . gmdate('Y-m-d-His', (int) $race['time']) . '.json';
            }

            $filesystem = new Filesystem();
            $filesystem->dumpFile($this->getPathToJsonFiles() . '/special.params', $argument);
        }
    }

    public function deleteGeneratedFiles(): void
    {
        if ($this->Directory === null) {
            return;
        }

        new Filesystem()->remove($this->getPathToJsonFiles());
        $this->Directory = null;
    }
}
