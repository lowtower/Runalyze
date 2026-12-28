<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\EquipmentDetails;
use App\Component\Activity\Export\File\Types;
use App\Component\Activity\TagDetails;
use App\Entity\Account;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DatabaseException;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Serializer\Encoder\CsvEncoder;
use Symfony\Contracts\Translation\TranslatorInterface;
use ZipStream\ZipStream;

/**
 * Archive with one file per activity and a table of all activities, because activities without recorded data have no file.
 */
final readonly class ActivityArchive
{
    public const string TABLE_FILENAME = 'activities.csv';

    public function __construct(
        private Connection $connection,
        private ActivityPresentationContextFactory $contextFactory,
        private TranslatorInterface $translator,
        #[Autowire(param: 'app.database_prefix')]
        private string $databasePrefix,
        private Filesystem $filesystem
    ) {}

    /**
     * @param int $fileType see constants of Types
     * @throws DatabaseException
     * @throws InvalidArgumentException if the file type is unknown
     * @throws IOException if the archive cannot be written
     */
    public function create(string $filename, Account $account, int $fileType): void
    {
        $temporaryFilename = $this->filesystem->tempnam(dirname($filename), '.backup-', '.tmp');

        try {
            $this->write($temporaryFilename, $account, $fileType);
            $this->filesystem->rename($temporaryFilename, $filename);
        } finally {
            $this->filesystem->remove($temporaryFilename);
        }
    }

    private function write(string $filename, Account $account, int $fileType): void
    {
        $stream = fopen($filename, 'wb') ?: throw new IOException('The archive cannot be opened for writing.', path: $filename);

        try {
            $archive = new ZipStream(outputStream: $stream, sendHttpHeaders: false);
            $table = [];

            foreach ($this->activityIds($account) as $activityId) {
                $context = $this->contextFactory->create($activityId, $account);
                $exporter = Types::get($fileType, $context, $this->translator);
                $activityFilename = '';

                if ($exporter->isPossible()) {
                    $activityFilename = $exporter->filename();
                    $exporter->createFileWithoutDirectDownload();
                    $archive->addFile($activityFilename, $exporter->fileContent());
                }

                $table[] = $this->tableRow($context, $activityFilename);
            }

            $archive->addFile(self::TABLE_FILENAME, new CsvEncoder()->encode($table, CsvEncoder::FORMAT, [
                CsvEncoder::ESCAPE_FORMULAS_KEY => true,
                CsvEncoder::OUTPUT_UTF8_BOM_KEY => true,
            ]));
            $archive->finish();
        } finally {
            fclose($stream);
        }
    }

    /**
     * @return list<int>
     * @throws DatabaseException
     */
    private function activityIds(Account $account): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn(
            'SELECT `id` FROM `' . $this->databasePrefix . 'training` WHERE `accountid` = ? ORDER BY `time`, `id`',
            [$account->getId()]
        ));
    }

    /**
     * @return array<string, float|int|string|null>
     */
    private function tableRow(ActivityPresentationContext $context, string $filename): array
    {
        $activity = $context->activity();

        return [
            'id' => $activity->id(),
            'local_start_time' => gmdate('Y-m-d H:i:s', $activity->timestamp()),
            'sport' => $context->sport()->name,
            'type' => $context->typeName(),
            'title' => $activity->title(),
            'distance_km' => $activity->distance(),
            'duration_s' => $activity->duration(),
            'elapsed_time_s' => $activity->elapsedTime(),
            'elevation_gain_m' => $activity->elevation(),
            'energy_kcal' => $activity->energy(),
            'average_heart_rate_bpm' => $activity->hrAvg(),
            'maximum_heart_rate_bpm' => $activity->hrMax(),
            'cadence_rpm' => $activity->cadence(),
            'power_w' => $activity->power(),
            'rpe' => $activity->rpe(),
            'trimp' => $activity->trimp(),
            'vo2max' => $activity->vo2maxByHeartRate(),
            'route' => $context->visibleRouteName(),
            'equipment' => implode(', ', array_map(static fn (EquipmentDetails $equipment): string => $equipment->name, $context->equipment())),
            'tags' => implode(', ', array_map(static fn (TagDetails $tag): string => $tag->name, $context->tags())),
            'partners' => implode(', ', $activity->partners()),
            'notes' => $activity->notes(),
            'file' => $filename,
        ];
    }
}
