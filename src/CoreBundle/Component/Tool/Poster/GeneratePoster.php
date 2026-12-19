<?php

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Poster;

use LogicException;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

class GeneratePoster
{
    /**
     * @var string[]
     */
    protected array $Parameter = [];

    protected ?string $Filename = null;

    public function __construct(
        #[Autowire(param: 'kernel.project_dir')]
        protected string $projectDir,
        #[Autowire(param: 'app.python3_path')]
        protected string $Python3Path,
        protected TrainingRepository $TrainingRepository
    ) {}

    protected function pathToRepository(): string
    {
        return $this->projectDir . '/vendor/runalyze/gpxtrackposter/';
    }

    protected function pathToSvgDirectory(): string
    {
        return $this->projectDir . '/var/poster/';
    }

    protected function generateRandomFileName(): void
    {
        $this->Filename = bin2hex(random_bytes(16)) . '.svg';
    }

    /**
     * @return string path to generated file
     * @throws LogicException if no poster command has been built
     * @throws ProcessFailedException
     */
    public function generate(): string
    {
        if ($this->Filename === null || $this->Parameter === []) {
            throw new LogicException('No poster command has been built.');
        }

        $command = array_merge(
            [$this->Python3Path, '-m', 'gpxtrackposter.cli'],
            $this->Parameter
        );
        $builder = new Process($command);
        $builder->setWorkingDirectory($this->pathToRepository())
            ->run();

        if (! $builder->isSuccessful()) {
            throw new ProcessFailedException($builder);
        }

        return $this->pathToSvgDirectory() . $this->Filename;
    }

    public function buildCommand(string $type, string $jsonDir, int $year, Account $account, Sport $sport, ?string $title, string $backgroundColor, string $trackColor, string $textColor, string $raceColor): void
    {
        $this->deleteSvg();
        $this->generateRandomFileName();

        $this->Parameter = [
            '--json-dir', $jsonDir,
            '--athlete', $account->getUsername(),
            '--year', (string) $year,
            '--output', $this->pathToSvgDirectory() . $this->Filename,
            '--type', $type,
            '--title', $title ?? '',
            '--background-color', $backgroundColor,
            '--track-color', $trackColor,
            '--text-color', $textColor,
            '--special-color', $raceColor,
        ];

        $this->addStatsParameter($account, $sport, $year);

        if (new Filesystem()->exists($jsonDir . '/special.params')) {
            $specialParams = file_get_contents($jsonDir . '/special.params');
            if ($specialParams !== false) {
                $this->Parameter = array_merge($this->Parameter, explode(' ', trim($specialParams)));
            }
        }
    }

    private function addStatsParameter(Account $account, Sport $sport, int $year): void
    {
        $stats = $this->TrainingRepository->getStatsForPoster($account, $sport, $year)
            ->getArrayResult();
        $data = $stats[0];

        $this->Parameter[] = '--stat-num';
        $this->Parameter[] = (string) (int) $data['num'];
        $this->Parameter[] = '--stat-total';
        $this->Parameter[] = (string) (float) $data['total_distance'];
        $this->Parameter[] = '--stat-min';
        $this->Parameter[] = (string) (float) $data['min_distance'];
        $this->Parameter[] = '--stat-max';
        $this->Parameter[] = (string) (float) $data['max_distance'];
    }

    /**
     * @return array<int, string>
     */
    public function availablePosterTypes(): array
    {
        return ['grid', 'calendar', 'circular', 'heatmap'];
    }

    public function deleteSvg(): void
    {
        if ($this->Filename === null) {
            return;
        }

        new Filesystem()->remove($this->pathToSvgDirectory() . $this->Filename);
        $this->Filename = null;
        $this->Parameter = [];
    }
}
