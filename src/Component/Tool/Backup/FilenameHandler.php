<?php

declare(strict_types=1);

namespace App\Component\Tool\Backup;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;

class FilenameHandler
{
    public const string FILENAME_PREFIX = 'runalyze-backup';

    public const string JSON_FORMAT = 'json.gz';

    public const string SQL_FORMAT = 'sql.gz';

    public const string TCX_FORMAT = 'tcx.zip';

    public const string GPX_FORMAT = 'gpx.zip';

    private const array EXPORT_FORMATS = [self::JSON_FORMAT, self::SQL_FORMAT, self::TCX_FORMAT, self::GPX_FORMAT];

    protected string $RunalyzeVersion = 'x';

    public function __construct(
        protected int $AccountId,
        private readonly ClockInterface $clock = new NativeClock()
    ) {}

    public function setRunalyzeVersion(string $version): void
    {
        $this->RunalyzeVersion = $version;
    }

    public function generateInternalFilename(string $extension): string
    {
        return sprintf(
            '%s-%s-%s-%s-%s.%s',
            $this->AccountId,
            self::FILENAME_PREFIX,
            $this->clock->now()->format('Ymd-Hi'),
            $this->RunalyzeVersion,
            bin2hex(random_bytes(4)),
            $extension
        );
    }

    /**
     * Server-generated filename for uploaded import files. The client-supplied
     * original filename must never be used as a storage path: it is fully
     * user-controlled (including path components) and would collide between
     * accounts in the shared import directory.
     */
    public function generateImportFilename(): string
    {
        return sprintf(
            '%s-import-%s-%s.%s',
            $this->AccountId,
            $this->clock->now()->format('Ymd-Hi'),
            bin2hex(random_bytes(4)),
            self::JSON_FORMAT
        );
    }

    public function isValidImportExtension(string $extension): bool
    {
        return $extension === self::JSON_FORMAT;
    }

    public function isValidExportExtension(string $extension): bool
    {
        return in_array($extension, self::EXPORT_FORMATS, true);
    }

    public function validateInternalFilename(string $internalFilename): bool
    {
        return $this->validateInternalPrefix($internalFilename) && self::validateFileExtension($internalFilename);
    }

    protected function validateInternalPrefix(string $internalFilename): bool
    {
        $expectedPrefix = $this->AccountId . '-' . self::FILENAME_PREFIX . '-';

        return
            $internalFilename !== ''
            && $internalFilename === basename($internalFilename)
            && ! str_contains($internalFilename, '\\')
            && ! str_contains($internalFilename, "\0")
            && str_starts_with($internalFilename, $expectedPrefix)
        ;
    }

    public static function validateFileExtension(string $completeFilename): bool
    {
        return array_any(self::EXPORT_FORMATS, static fn (string $format): bool => str_ends_with($completeFilename, $format));
    }

    public static function validateImportFileExtension(string $completeFilename): bool
    {
        return str_ends_with($completeFilename, self::JSON_FORMAT);
    }

    public function generatePublicFilename(string $internalFilename): string
    {
        return substr($internalFilename, strlen($this->AccountId . '-' . self::FILENAME_PREFIX) + 1);
    }

    public function validatePublicFilename(string $publicFilename): bool
    {
        return $this->validateInternalFilename($this->transformPublicToInternalFilename($publicFilename));
    }

    public function transformPublicToInternalFilename(string $publicFilename): string
    {
        return $this->AccountId . '-' . self::FILENAME_PREFIX . '-' . $publicFilename;
    }
}
