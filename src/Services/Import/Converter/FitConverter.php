<?php

declare(strict_types=1);

namespace App\Services\Import\Converter;

use App\Services\Import\Exception\InstallationSpecificException;
use App\Services\Import\Exception\ParserException;
use App\Services\Import\Exception\UnexpectedContentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class FitConverter extends AbstractShellBasedFileTypeConverter
{
    public const string PERL_FIT_ERROR_MESSAGE_START = 'main::Garmin::FIT';

    public const string PERL_GENERAL_MESSAGE_START = 'perl: warning:';

    public function __construct(
        #[Autowire(param: 'app.perl_path')]
        protected string $PathToPerl,
        #[Autowire('%kernel.project_dir%/tools/perl/fittorunalyze.pl')]
        protected string $PathToFitPerlScript,
        #[Autowire(param: 'app.fit_decoder_path')]
        private readonly string $pathToFitDecoder
    ) {}

    /**
     * @throws InstallationSpecificException if the FIT decoder is not installed
     * @throws ParserException if the file cannot be converted
     */
    public function convertFile(string $inputFile): string
    {
        if ($this->pathToFitDecoder !== '' && ! is_executable($this->pathToFitDecoder)) {
            throw new InstallationSpecificException(sprintf(
                'The FIT decoder "%s" is not installed. See docs/lamp-installation.md, or leave FIT_DECODER_PATH empty to use Perl.',
                $this->pathToFitDecoder
            ));
        }

        return parent::convertFile($inputFile);
    }

    public function getConvertibleFileExtension(): string
    {
        return 'fit';
    }

    public function getConvertedFileName(string $inputFile): string
    {
        return $inputFile . 'temp';
    }

    protected function buildCommand(string $inputFile, string $outputFile): string
    {
        if ($this->pathToFitDecoder !== '') {
            return sprintf(
                '%s %s 1>%s',
                escapeshellarg($this->pathToFitDecoder),
                escapeshellarg($inputFile),
                escapeshellarg($outputFile)
            );
        }

        return sprintf(
            '%s %s %s 1>%s',
            escapeshellarg($this->PathToPerl),
            escapeshellarg($this->PathToFitPerlScript),
            escapeshellarg($inputFile),
            escapeshellarg($outputFile)
        );
    }

    /**
     * @throws UnexpectedContentException
     * @throws InstallationSpecificException
     * @throws ParserException
     */
    protected function checkFirstLineOfOutput(string $firstLine): void
    {
        if (trim($firstLine) !== 'SUCCESS') {
            $message = 'Reading *.fit-file failed. First line was "' . $firstLine . '".';

            if (str_starts_with($firstLine, self::PERL_FIT_ERROR_MESSAGE_START)) {
                throw new UnexpectedContentException($message);
            }

            if (str_starts_with($firstLine, self::PERL_GENERAL_MESSAGE_START)) {
                $message .= PHP_EOL . PHP_EOL . 'See https://github.com/lowtower/Runalyze/wiki/Troubleshooting#an-import-fails-or-data-is-missing';

                throw new InstallationSpecificException($message);
            }

            throw new ParserException($message);
        }
    }
}
