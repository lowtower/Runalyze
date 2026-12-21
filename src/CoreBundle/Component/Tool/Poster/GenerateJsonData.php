<?php

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Poster;

use Doctrine\ORM\Query;
use JsonException;
use LogicException;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Repository\RaceresultRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Model;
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

        $query = $this->TrainingRepository->getQueryForJsonPosterData($account, $sport, $year);
        $result = $query->toIterable([], Query::HYDRATE_SCALAR);

        foreach ($result as $data) {
            $json = [
                'start' => date('Y-m-d H:i:s', $data['time']),
                'end' => date('Y-m-d H:i:s', $data['time'] + $data['s']),
                'length' => 1000.0 * (float) $data['distance'],
                'segments' => $this->getSegmentsFor($data['geohashes'], $data['distance']),
            ];
            $filesystem->dumpFile($this->getPathToJsonFiles() . '/' . date('Y-m-d-His', $data['time']) . '.json', json_encode($json, JSON_THROW_ON_ERROR));
        }

        $this->listSpecialFiles($account, $sport, $year);
    }

    /**
     * @return list<list<array{lat: float, lng: float}>>
     */
    protected function getSegmentsFor(string $geohashLine, float $distance): array
    {
        $segments = [];
        $segments[] = [];

        if ($geohashLine === '') {
            return $segments;
        }

        $loop = new Model\Route\Loop(new Model\Route\Entity([
            Model\Route\Entity::GEOHASHES => $geohashLine,
        ]));
        $loop->setStepSize(5);

        $pauseLimit = 50 * 5 * $distance / $loop->num();
        $currentSegment = 0;

        while ($loop->nextStep()) {
            if ($loop->geohash() !== '7zzzzzzzzzzz') {
                $coordinate = $loop->coordinate();
                $segments[$currentSegment][] = [
                    'lat' => (float) $coordinate->getLatitude(),
                    'lng' => (float) $coordinate->getLongitude(),
                ];

                if ($loop->calculatedStepDistance() > $pauseLimit) {
                    $segments[] = [];
                    $currentSegment++;
                }
            }
        }

        return array_values($segments);
    }

    protected function listSpecialFiles(Account $account, Sport $sport, int $year): void
    {
        $races = $this->RaceresultRepository->findForSportAndYear($account, $sport, $year);

        if ($races !== []) {
            $argument = '';

            foreach ($races as $race) {
                $argument .= ' --special ' . date('Y-m-d-His', (int) $race['time']) . '.json';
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
