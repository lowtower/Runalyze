<?php

declare(strict_types=1);

namespace App\Services\Import;

use DateTimeZone;
use Exception;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SQLite3;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class TimezoneLookup
{
    /**
     * Beijing time is the official time in Xinjiang, where the boundary data also contains the local Asia/Urumqi.
     */
    private const array OFFICIAL_ZONES = [
        'Asia/Shanghai,Asia/Urumqi' => 'Asia/Shanghai',
    ];

    private ?PolygonLookup $index = null;

    private ?TimezoneLookupException $failure = null;

    public function __construct(
        #[Autowire('%app.data_directory%/timezone.sqlite')]
        private readonly string $path,
        private bool $SilentExceptions = false,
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
        if ($this->failure instanceof TimezoneLookupException) {
            if (! $this->SilentExceptions) {
                throw $this->failure;
            }

            return false;
        }

        try {
            $this->index ??= new PolygonLookup(new SQLite3($this->path, SQLITE3_OPEN_READONLY));
        } catch (Exception $exception) {
            $this->fail($exception);

            return false;
        }

        return true;
    }

    /**
     * @throws TimezoneLookupException
     */
    public function getTimezoneForCoordinate(float $longitude, float $latitude): ?string
    {
        if (! $this->isPossible()) {
            return null;
        }

        try {
            $zones = $this->index?->zones($longitude, $latitude) ?? [];
            $zone = count($zones) === 1 ? $zones[0] : self::OFFICIAL_ZONES[implode(',', $zones)] ?? null;
            if ($zone !== null) {
                return new DateTimeZone($zone)->getName();
            }
        } catch (Exception $exception) {
            $this->fail($exception);
        }

        return null;
    }

    /**
     * @throws TimezoneLookupException
     */
    private function fail(Exception $exception): void
    {
        $this->failure = new TimezoneLookupException(
            is_file($this->path) ? TimezoneLookupException::INVALID_DATABASE : TimezoneLookupException::TIMEZONE_DB_NOT_AVAILABLE,
            0,
            $exception
        );
        if (! $this->SilentExceptions) {
            throw $this->failure;
        }

        $this->logger->warning('Timezone lookup is not available.', [
            'exception' => $this->failure,
        ]);
    }
}
