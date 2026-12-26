<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Runalyze\Bundle\CoreBundle\Services\Import\Converter\ExtractionLimit;
use Runalyze\Bundle\CoreBundle\Services\Import\Converter\FileTypeConverterInterface;
use Runalyze\Bundle\CoreBundle\Services\Import\Converter\FitConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\Converter\KmzConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\Converter\TtbinConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\Converter\ZipConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityDataContainer;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\DamagedFileException;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\ParserException;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;
use Runalyze\Bundle\CoreBundle\Services\Import\Parser\FileContentAwareParserInterface;
use Runalyze\Bundle\CoreBundle\Services\Import\Parser\FileExtensionToParserMapping;
use Runalyze\Bundle\CoreBundle\Services\Import\Parser\FileNameAwareParserInterface;
use Runalyze\Bundle\CoreBundle\Services\Import\Parser\ParserInterface;
use Runalyze\Bundle\CoreBundle\Services\Import\Parser\PauseDetectionCapableParserInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

class FileImporter
{
    /**
     * Parsers that read the complete content need several times the memory of the file size
     */
    private const int MAX_CONTENT_SIZE = 104_857_600;

    private readonly ExtractionLimit $extractionLimit;

    /**
     * @var list<FileTypeConverterInterface>
     */
    protected array $Converter;

    protected ZipConverter $ZipConverter;

    protected FileExtensionToParserMapping $ParserMapping;

    /**
     * @var ParserException[]
     */
    protected array $ConverterExceptions = [];

    protected bool $RemoveFiles = true;

    public function __construct(
        FitConverter $fitConverter,
        TtbinConverter $ttbinConverter,
        #[Autowire('%app.data_directory%/import/activity/failed')]
        protected ?string $DirectoryForFailedImports = null,
        #[WithMonologChannel('activity_uploads')]
        private readonly LoggerInterface $logger = new NullLogger(),
        protected readonly Filesystem $Filesystem = new Filesystem()
    ) {
        $this->extractionLimit = new ExtractionLimit();
        $this->ParserMapping = new FileExtensionToParserMapping();
        $this->Converter = [$fitConverter, $ttbinConverter, new KmzConverter($this->extractionLimit)];
        $this->ZipConverter = new ZipConverter($this->getSupportedFileExtensions(), $this->extractionLimit);
    }

    public function disableFileDeletion(bool $flag = true): void
    {
        $this->RemoveFiles = ! $flag;
    }

    protected function remove(string $fileName): void
    {
        if (! $this->RemoveFiles) {
            return;
        }

        try {
            $this->Filesystem->remove($fileName);
        } catch (IOException $ioException) {
            $this->logger->warning('Imported file could not be removed.', [
                'file' => $fileName,
                'exception' => $ioException,
            ]);
        }
    }

    /**
     * @return list<string>
     */
    public function getSupportedFileExtensions(): array
    {
        return array_merge(
            array_keys(FileExtensionToParserMapping::MAPPING),
            array_map(fn (FileTypeConverterInterface $converter): string => $converter->getConvertibleFileExtension(), $this->Converter),
            ['zip']
        );
    }

    /**
     * @param string[] $fileNames
     */
    public function importFiles(array $fileNames, bool $detectPauses = true): FileImportResultCollection
    {
        $this->ConverterExceptions = [];
        $results = new FileImportResultCollection();

        foreach ($fileNames as $fileName) {
            $results->merge($this->parseFileIntoResults($fileName, $detectPauses));
        }

        return $this->handleResults($results);
    }

    public function importSingleFile(string $fileName, bool $detectPauses = true): FileImportResultCollection
    {
        $this->ConverterExceptions = [];

        return $this->handleResults($this->parseFileIntoResults($fileName, $detectPauses));
    }

    private function parseFileIntoResults(string $fileName, bool $detectPauses): FileImportResultCollection
    {
        $results = new FileImportResultCollection();
        $this->extractionLimit->reset();
        $convertedFileNames = $this->tryToConvertFileNameIfRequired($fileName);

        foreach ($convertedFileNames as $convertedFileName) {
            $results->add($this->getFileImportResultFor($convertedFileName, $fileName, $detectPauses));
        }

        return $results;
    }

    protected function handleResults(FileImportResultCollection $results): FileImportResultCollection
    {
        $this->findAndMergeRelatedHrmAndGpx($results);

        $this->logFileImports($results);

        return $results;
    }

    protected function findAndMergeRelatedHrmAndGpx(FileImportResultCollection $results): void
    {
        $matchingIndices = [];
        $lookupTable = array_flip($results->getAllFileNames());

        foreach ($lookupTable as $fileName => $index) {
            if (str_ends_with($fileName, '.hrm') && isset($lookupTable[substr($fileName, 0, -4) . '.gpx'])) {
                $matchingIndices[$index] = $lookupTable[substr($fileName, 0, -4) . '.gpx'];
            }
        }

        if ($matchingIndices !== []) {
            $this->mergeResultsOfRelatedHrmAndGpx($results, $matchingIndices);
        }
    }

    /**
     * @param array<int, int> $matchingIndices
     */
    protected function mergeResultsOfRelatedHrmAndGpx(FileImportResultCollection $results, array $matchingIndices): void
    {
        foreach ($matchingIndices as $firstIndex => $secondIndex) {
            if ($results[$firstIndex]->getNumberOfActivities() === 0 || $results[$secondIndex]->getNumberOfActivities() === 0) {
                continue;
            }

            $results->offsetSet(
                null,
                new FileImportResult(
                    [$results[$firstIndex]->getContainer(0)->mergedWith($results[$secondIndex]->getContainer(0))],
                    $results[$firstIndex]->getFileName(),
                    $results[$firstIndex]->getOriginalFileName(),
                    relatedOriginalFileName: $results[$secondIndex]->getOriginalFileName()
                )
            );

            $this->remove($results[$secondIndex]->getFileName());

            unset($results[$firstIndex]);
            unset($results[$secondIndex]);
        }

        $results->reindex();
    }

    protected function getFileImportResultFor(string $fileName, string $originalFileName, bool $detectPauses): FileImportResult
    {
        try {
            return new FileImportResult(
                $this->parseSingleFile($fileName, $detectPauses),
                $fileName,
                $originalFileName
            );
        } catch (ParserException $parserException) {
            return new FileImportResult([], $fileName, $originalFileName, $parserException);
        } catch (Throwable $throwable) {
            return new FileImportResult([], $fileName, $originalFileName, new DamagedFileException($throwable));
        }
    }

    /**
     * @return string[] converted file names
     */
    protected function tryToConvertFileNameIfRequired(string $fileName): array
    {
        try {
            return $this->convertFileNameIfRequired($fileName);
        } catch (ParserException $parserException) {
            $this->ConverterExceptions[$fileName] = $parserException;
        }

        return [$fileName];
    }

    /**
     * @return string[] converted file names
     */
    protected function convertFileNameIfRequired(string $fileName): array
    {
        $extension = mb_strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if ($extension === 'zip') {
            $allConvertedFileNames = [];
            $zipFiles = $this->ZipConverter->convertFile($fileName);

            foreach ($zipFiles as $zipFile) {
                $convertedFiles = $this->tryToConvertFileNameIfRequired($zipFile);
                $allConvertedFileNames = array_merge($allConvertedFileNames, $convertedFiles);

                if ($convertedFiles != [$zipFile]) {
                    $this->remove($zipFile);
                }
            }

            return $allConvertedFileNames;
        }

        foreach ($this->Converter as $converter) {
            if ($converter->getConvertibleFileExtension() == $extension) {
                $result = $converter->convertFile($fileName);

                return is_array($result) ? $result : [$result];
            }
        }

        return [$fileName];
    }

    /**
     * @return ActivityDataContainer[]
     *
     * @throws UnsupportedFileException
     * @throws ParserException
     */
    protected function parseSingleFile(string $fileName, bool $detectPauses): array
    {
        if (isset($this->ConverterExceptions[$fileName])) {
            throw $this->ConverterExceptions[$fileName];
        }

        $extension = pathinfo($fileName, PATHINFO_EXTENSION);
        $fileBasename = pathinfo($fileName, PATHINFO_BASENAME);
        $parserClass = $this->ParserMapping->getParserClassFor($extension);

        if ($parserClass === null) {
            throw new UnsupportedFileException('Unsupported file extension.');
        }

        /** @var ParserInterface $parser */
        $parser = new $parserClass();

        if ($parser instanceof PauseDetectionCapableParserInterface) {
            $parser->activatePauseDetection($detectPauses);
        }

        $this->letParserParseFile($parser, $fileName);

        $container = [];
        $numContainer = $parser->getNumberOfActivities();

        for ($i = 0; $i < $numContainer; ++$i) {
            $actDataCont = $parser->getActivityDataContainer($i);
            // TSC: store filename for futher use
            $actDataCont->Metadata->setUploadedFilename($fileBasename);

            $container[] = $actDataCont;
        }

        return $container;
    }

    /**
     * @throws ParserException
     */
    protected function letParserParseFile(ParserInterface $parser, string $fileName): void
    {
        if ($parser instanceof LoggerAwareInterface) {
            $parser->setLogger($this->logger);
        }

        if ($parser instanceof FileNameAwareParserInterface) {
            $parser->setFileName($fileName);
        } elseif ($parser instanceof FileContentAwareParserInterface) {
            if (is_file($fileName) && filesize($fileName) > self::MAX_CONTENT_SIZE) {
                throw new UnsupportedFileException('The file is too large.');
            }

            if (file_exists($fileName) && $content = file_get_contents($fileName)) {
                $parser->setFileContent($content);
            } else {
                throw new ParserException('Cannot open file.');
            }
        } else {
            throw new ParserException('Chosen parser has no method to set file name or content.');
        }

        $parser->parse();
    }

    protected function logFileImports(FileImportResultCollection $results): void
    {
        // A successful ZIP entry must not delete an archive needed for failure diagnostics.
        foreach ($results as $result) {
            if ($result->isFailed()) {
                $this->logSingleFileImport($result);
            }
        }

        foreach ($results as $result) {
            if (! $result->isFailed()) {
                $this->logSingleFileImport($result);
            }
        }
    }

    protected function logSingleFileImport(FileImportResult $result): void
    {
        if ($result->isFailed()) {
            $this->logger->error(sprintf('File upload of %s failed.', $this->getFileNameForLog($result)), [
                'exception' => $result->getException(),
            ]);

            if ($this->DirectoryForFailedImports !== null && $this->DirectoryForFailedImports !== '') {
                try {
                    $source = $result->getOriginalFileName();
                    if (is_file($source)) {
                        $directory = $this->DirectoryForFailedImports . '/' . bin2hex(random_bytes(16));
                        $this->Filesystem->mkdir($directory, 0700);
                        $this->Filesystem->rename($source, $directory . '/' . basename($source));
                    }
                } catch (IOException $e) {
                    $this->logger->warning('File cannot be renamed.', [
                        'file' => $result->getOriginalFileName(),
                        'exception' => $e,
                    ]);
                }
            } else {
                $this->remove($result->getOriginalFileName());
            }
        } else {
            $this->logger->info(sprintf('Successful file upload of %s.', $this->getFileNameForLog($result)));
            $this->remove($result->getOriginalFileName());
        }

        if ($result->getOriginalFileName() !== $result->getFileName()) {
            $this->remove($result->getFileName());
        }
    }

    protected function getFileNameForLog(FileImportResult $result): string
    {
        if ($result->getOriginalFileName() !== $result->getFileName()) {
            return sprintf('%s (original %s)', pathinfo($result->getFileName(), PATHINFO_BASENAME), pathinfo($result->getOriginalFileName(), PATHINFO_BASENAME));
        }

        return pathinfo($result->getFileName(), PATHINFO_BASENAME);
    }
}
