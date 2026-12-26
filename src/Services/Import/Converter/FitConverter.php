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
        #[Autowire('%kernel.project_dir%/call/perl/fittorunalyze.pl')]
        protected string $PathToFitPerlScript
    ) {}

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
        return sprintf(
            '%s %s %s 1>%s',
            escapeshellarg($this->PathToPerl),
            escapeshellarg($this->PathToFitPerlScript),
            escapeshellarg($inputFile),
            escapeshellarg($outputFile)
        );
    }

    protected function checkFirstLineOfOutput(string $firstLine): void
    {
        if (trim($firstLine) !== 'SUCCESS') {
            $message = 'Reading *.fit-file failed. First line was "' . $firstLine . '".';

            if (str_starts_with($firstLine, self::PERL_FIT_ERROR_MESSAGE_START)) {
                throw new UnexpectedContentException($message);
            }

            if (str_starts_with($firstLine, self::PERL_GENERAL_MESSAGE_START)) {
                $message .= PHP_EOL . PHP_EOL . 'See https://github.com/Runalyze/Runalyze/issues/1701';

                throw new InstallationSpecificException($message);
            }

            throw new ParserException($message);
        }
    }
}
