<?php

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Configuration\Category\ActivityView as LegacyActivityView;
use Runalyze\Parameter\Application\ElevationMethod;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends AbstractCategory<LegacyActivityView>
 */
class ActivityView extends AbstractCategory
{
    private readonly TranslatorInterface $translator;

    /**
     * @param array<string, mixed> $variables
     */
    public function __construct(
        array $variables = [],
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($variables, $translator);
    }

    /**
     * @return array<string, string>
     */
    public function getDefaultVariables(): array
    {
        return [
            'GMAP_PATH_PRECISION' => '5',
            'GMAP_PATH_BREAK' => '15',
            'TRAINING_LEAFLET_LAYER' => 'OpenStreetMap',
            'TRAINING_MAP_SHOW_FIRST' => 'false',
            'TRAINING_MAP_ZOOM_ON_SCROLL' => 'false',
            'TRAINING_PLOT_SMOOTH' => 'false',
            'TRAINING_PLOT_XAXIS_TIME' => 'false',
            'TRAINING_PLOT_MODE' => 'all',
            'TRAINING_PLOT_PRECISION' => '200points',
            'TRAINING_PLOT_SPLITS_ZERO' => 'true',
            'PACE_Y_LIMIT_MIN' => '0',
            'PACE_Y_LIMIT_MAX' => '0',
            'PACE_Y_AXIS_TYPE' => 'AS_SPEED',
            'PACE_HIDE_OUTLIERS' => 'false',
            'TRAINING_DECIMALS' => '1',
            'SHOW_SECTIONS_FULLHEIGHT' => 'false',
            'ELEVATION_METHOD' => 'treshold',
            'ELEVATION_TRESHOLD' => '3',
        ];
    }

    public function getElevationCalculationMethod(): \Runalyze\Parameter\Application\ElevationMethod
    {
        $method = new ElevationMethod($this->translator);
        $method->setFromString($this->Variables['ELEVATION_METHOD']);

        return $method;
    }

    public function getElevationCalculationThreshold(): int
    {
        return (int) $this->Variables['ELEVATION_TRESHOLD'];
    }

    public function getMapLayer(): string
    {
        return $this->Variables['TRAINING_LEAFLET_LAYER'];
    }

    public function updateMapLayer(string $layer): void
    {
        $this->Variables['TRAINING_LEAFLET_LAYER'] = $layer;
    }

    protected function getLegacyCategoryName(): string
    {
        return LegacyActivityView::class;
    }
}
