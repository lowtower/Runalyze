<?php

declare(strict_types=1);

namespace App\Services\ElevationCorrection;

use App\Services\ElevationCorrection\Exception\InvalidResponseException;
use App\Services\ElevationCorrection\Exception\NoResponseException;
use App\Services\ElevationCorrection\Exception\StrategyException;
use App\Services\ElevationCorrection\Exception\TileNotAvailableException;
use App\Services\PausingHttpClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Tito10047\HgtReader\Coordinate;
use Tito10047\HgtReader\DataSource\ElevationDataSourceInterface;
use Tito10047\HgtReader\DataSource\FileDataSource;
use Tito10047\HgtReader\Resolution;
use Tito10047\HgtReader\TileProvider\TileProviderInterface;

/**
 * Keeps every tile of 1° x 1° permanently, so that each area is requested only once.
 *
 * @see https://github.com/tilezen/joerd/blob/master/docs/formats.md#skadi
 */
final readonly class TerrainTileProvider implements TileProviderInterface
{
    /**
     * A tile has up to 20 MB, which takes longer than the usual requests to external providers.
     *
     * @var int [s]
     */
    private const int MAX_DOWNLOAD_DURATION = 60;

    public function __construct(
        #[Autowire('%app.data_directory%/terrain-tiles')]
        private string $directory,
        #[Autowire(param: 'app.terrain_tiles_url')]
        private string $url,
        #[Autowire(param: 'app.terrain_tiles_download')]
        private bool $downloadIsEnabled,
        #[Autowire(service: PausingHttpClient::class)]
        private HttpClientInterface $httpClient,
        private Filesystem $filesystem
    ) {}

    /**
     * @throws StrategyException if the tile is neither stored nor can be downloaded
     */
    public function getTileSource(Coordinate $coordinate): ElevationDataSourceInterface
    {
        $name = $coordinate->getTileName();
        $path = $this->directory . '/' . $name;

        if (! is_file($path)) {
            $this->filesystem->dumpFile($path, $this->download($name));
        }

        return new FileDataSource($path);
    }

    /**
     * @throws StrategyException
     */
    private function download(string $name): string
    {
        if (! $this->downloadIsEnabled) {
            throw new TileNotAvailableException('The terrain tile is not stored and downloads are disabled.');
        }

        try {
            $content = $this->httpClient->request('GET', sprintf('%s/%s/%s.gz', rtrim($this->url, '/'), substr($name, 0, 3), $name), [
                'max_duration' => self::MAX_DOWNLOAD_DURATION,
            ])->getContent();
        } catch (ClientExceptionInterface $exception) {
            throw new TileNotAvailableException('The terrain tile does not exist.', previous: $exception);
        } catch (ExceptionInterface $exception) {
            throw new NoResponseException('The terrain tile could not be downloaded.', previous: $exception);
        }

        $size = Resolution::Arc1->getMeasurementsPerDegree() ** 2 * 2;
        $tile = @gzdecode($content, $size);

        if ($tile === false || strlen($tile) !== $size) {
            throw new InvalidResponseException('The downloaded terrain tile is damaged.');
        }

        return $tile;
    }
}
