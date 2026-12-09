<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Map;

use JsonException;

final class Map
{
    /**
     * @var list<Route>
     */
    private array $routes = [];

    /**
     * @var array{'lat.min': float, 'lng.min': float, 'lat.max': float, 'lng.max': float}|array{}
     */
    private array $bounds = [];

    public function __construct(
        private readonly string $id,
        private readonly string $layer,
        private readonly bool $scroll,
        private readonly string $errorMessage,
        private readonly int $height = 0,
        private readonly int $width = 0
    ) {}

    public function addRoute(Route $route): void
    {
        if (! $route->isEmpty()) {
            $this->routes[] = $route;
        }
    }

    /**
     * @param array{'lat.min': float, 'lng.min': float, 'lat.max': float, 'lng.max': float}|array{} $bounds
     */
    public function setBounds(array $bounds): void
    {
        $this->bounds = $bounds;
    }

    public function code(): string
    {
        if ($this->routes === []) {
            return '';
        }

        try {
            $configuration = json_encode([
                'layer' => $this->layer,
                'scroll' => $this->scroll,
                'bounds' => $this->bounds === [] ? [] : [
                    [$this->bounds['lat.min'], $this->bounds['lng.min']],
                    [$this->bounds['lat.max'], $this->bounds['lng.max']],
                ],
                'routes' => array_map(static fn (Route $route): array => $route->data(), $this->routes),
                'activeRoute' => $this->routes[0]->id(),
            ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (JsonException) {
            return '<p><em>' . htmlspecialchars($this->errorMessage, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</em></p>';
        }

        $style = '';

        if ($this->height > 0) {
            $style .= 'height:' . $this->height . 'px;';
        }

        if ($this->width > 0) {
            $style .= 'width:' . $this->width . 'px;';
        }

        return '<div id="' . htmlspecialchars($this->id, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" class="map"'
            . ($style === '' ? '' : ' style="' . $style . '"')
            . ' data-runalyze-map="' . htmlspecialchars($configuration, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"'
            . ' data-map-error="' . htmlspecialchars($this->errorMessage, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></div>';
    }
}
