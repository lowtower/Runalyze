<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class TimezoneLookup
{
    /**
     * @var \SQLite3|null|false
     */
    protected $SQLite;

    /**
     * @param string $PathToTimeZoneDatabase absolute path to database
     */
    public function __construct(
        #[Autowire('%app.data_directory%/timezone.sqlite')]
        protected string $PathToTimeZoneDatabase,
        #[Autowire(param: 'app.sqlite_mod_spatialite')]
        protected string $SpatialiteExtensionName,
        protected bool $SilentExceptions = false,
        #[WithMonologChannel('activity_uploads')]
        private readonly LoggerInterface $logger = new NullLogger()
    ) {}

    public function silentExceptions(bool $flag = true): void
    {
        $this->SilentExceptions = $flag;
    }

    /**
     * @throws TimezoneLookupException
     */
    public function isPossible(): bool
    {
        try {
            $sqLite = $this->getSQLite();

            if ($sqLite instanceof \SQLite3) {
                return true;
            }
        } catch (TimezoneLookupException $timezoneLookupException) {
            if (! $this->SilentExceptions) {
                throw $timezoneLookupException;
            }

            $this->logger->warning('Timezone lookup is not available.', [
                'exception' => $timezoneLookupException,
            ]);
        }

        return false;
    }

    public function getTimezoneForCoordinate(float $longitude, float $latitude): ?string
    {
        if ($this->isPossible() && $this->SQLite instanceof \SQLite3) {
            $query = $this->SQLite->query('SELECT `tzid` FROM `tz_world` WHERE ST_Contains(`geometry`, MakePoint(' . $longitude . ', ' . $latitude . '))');

            if (! is_bool($query)) {
                $result = $query->fetchArray();

                if ($result !== false && $result['tzid']) {
                    return $result['tzid'];
                }
            }
        }

        return null;
    }

    protected function getSQLite(): false|\SQLite3|null
    {
        if ($this->SQLite === null) {
            $this->tryToConnectToSQLite();
            $this->checkSpatialiteExtension();
        }

        return $this->SQLite;
    }

    /**
     * @throws TimezoneLookupException
     */
    protected function tryToConnectToSQLite(): void
    {
        if (! file_exists($this->PathToTimeZoneDatabase)) {
            throw new TimezoneLookupException(TimezoneLookupException::TIMEZONE_DB_NOT_AVAILABLE);
        }

        if (! class_exists('SQLite3')) {
            throw new TimezoneLookupException(TimezoneLookupException::SQLITE3_NOT_AVAILABLE);
        }

        $this->SQLite = new \SQLite3($this->PathToTimeZoneDatabase);

        try {
            $loaded = @$this->SQLite->loadExtension($this->SpatialiteExtensionName);
        } catch (\Exception) {
            $loaded = false;
        }

        if (! $loaded) {
            $this->SQLite->close();
            $this->SQLite = false;

            throw new TimezoneLookupException(TimezoneLookupException::SPATIALITE_NOT_AVAILABLE);
        }
    }

    /**
     * @throws TimezoneLookupException
     */
    protected function checkSpatialiteExtension(): void
    {
        if (! ($this->SQLite instanceof \SQLite3)) {
            $this->SQLite = false;

            return;
        }

        $query = @$this->SQLite->query('SELECT spatialite_version()');

        if (! $query) {
            $this->SQLite = false;

            throw new TimezoneLookupException(TimezoneLookupException::SPATIALITE_NOT_AVAILABLE);
        }
    }
}
