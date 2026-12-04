<?php

/**
 * This file contains class::ElevationInfo
 * @package Runalyze\DataObjects\Training\View
 */

use Runalyze\Activity\Elevation;
use Runalyze\Calculation;
use Runalyze\Configuration;
use Runalyze\Parameter\Application\ElevationMethod;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Display elevation info for a training
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View
 */
class ElevationInfo
{
    /**
     * Lowest point
     */
    protected int $lowestPoint = 0;

    /**
     * Highest point
     */
    protected int $highestPoint = 0;

    /**
     * Manual elevation
     */
    protected int $manualElevation = 0;

    /**
     * Calculated elevation
     */
    protected int $calculatedElevation = 0;

    private readonly TranslatorInterface $translator;

    public function __construct(
        protected \Runalyze\View\Activity\Context $Context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    public function display(): void
    {
        echo '<div class="panel-heading">';
        $this->displayHeader();
        echo '</div>';

        echo '<div class="panel-content">';

        if ($this->Context->hasRoute()) {
            $this->calculateValues();

            $this->displayStandardValues();
            $this->displayDifferentAlgorithms();
            $this->displayDifferentAlgorithmsWithOriginalData();
            $this->displayPlot();
            $this->displayElevationCorrection();
            $this->displayInformation();
        } else {
            $this->displayNoRouteAvailable();
        }

        echo '</div>';
    }

    protected function calculateValues()
    {
        $this->lowestPoint = min($this->Context->route()->elevations());
        $this->highestPoint = max($this->Context->route()->elevations());

        $this->manualElevation = $this->Context->activity()
            ->elevation();
        $this->calculatedElevation = $this->Context->route()
            ->elevation();
    }

    protected function displayHeader()
    {
        echo HTML::h1(sprintf($this->translator->trans('Elevation calculation for: %s'), $this->Context->dataview()->titleWithComment()));
    }

    protected function displayStandardValues()
    {
        if ($this->manualElevation !== $this->calculatedElevation) {
            $Linker = new Runalyze\View\Activity\Linker($this->Context->activity(), $this->translator);
            $useCalculatedValueLink = Ajax::window('<a class="small as-input" href="' . $Linker->urlToElevationInfo('use-calculated-value=true') . '">&raquo; ' . $this->translator->trans('apply data') . '</a>', 'normal');
        } else {
            $useCalculatedValueLink = '';
        }

        $Fieldset = new FormularFieldset($this->translator->trans('General data'));
        $html = '
            <div class="w50">
                <label>' . Ajax::tooltip($this->translator->trans('manual value'), $this->translator->trans('If you did not insert a value by hand, this value has been calculated.')) . '</label>
                <span class="as-input">' . Elevation::format($this->manualElevation) . '</span>
            </div>
            <div class="w50">
                <label>' . $this->translator->trans('Lowest point') . '</label>
                <span class="as-input">' . Elevation::format($this->lowestPoint) . '</span>
            </div>
            <div class="w50">
                <label>' . Ajax::tooltip($this->translator->trans('calculated value'), $this->translator->trans('This value is calculated with your current configuration. The saved value may be outdated.')) . '</label>
                <span class="as-input">' . Elevation::format($this->calculatedElevation) . '</span> ' . $useCalculatedValueLink . '
            </div>
            <div class="w50">
                <label>' . $this->translator->trans('Highest point') . '</label>
                <span class="as-input">' . Elevation::format($this->highestPoint) . '</span>
            </div>
            <div class="w50">
                <label>' . $this->translator->trans('avg.') . ' ' . $this->translator->trans('Gradient') . '</label>
                <span class="as-input">' . $this->Context->dataview()->gradientInPercent() . '</span>
            </div>
            <div class="w50">
                <label>' . $this->translator->trans('Up/Down') . '</label>
                <span class="as-input">+' . Elevation::format($this->Context->route()->elevationUp()) . ' / -' . Elevation::format($this->Context->route()->elevationDown()) . '</span>
            </div>
        ';
        // #TSC if the original FIT values available, add it
        if ($this->Context->activity()->fitTotalAscent() > 0 || $this->Context->activity()->fitTotalDescent() != 0) {
            $html .= '
            <div class="w50">
            </div>
            <div class="w50">
                <label>' . $this->translator->trans('Up/Down') . ' (FIT original)</label>
                <span class="as-input">+' . Elevation::format($this->Context->activity()->fitTotalAscent())
                                    . ' / -' . Elevation::format($this->Context->activity()->fitTotalDescent()) . '</span>
            </div>';
        }

        $Fieldset->setHtmlCode($html);
        $Fieldset->display();
    }

    protected function displayDifferentAlgorithms()
    {
        if (! $this->Context->route()->hasElevations()) {
            return;
        }

        $Code = $this->getDifferentAlgorithmsFor($this->Context->route()->elevations());
        $Code .= '<p class="small info">' . $this->translator->trans('You can choose the algorithm and threshold in the configuration window.') . '</p>';

        $Fieldset = new FormularFieldset($this->translator->trans('Elevation data for different algorithms/thresholds'));
        $Fieldset->setHtmlCode($Code);
        $Fieldset->display();
    }

    protected function displayDifferentAlgorithmsWithOriginalData()
    {
        if (! $this->Context->route()->hasOriginalElevations() || ! $this->Context->route()->elevationsCorrected()) {
            return;
        }

        $Fieldset = new FormularFieldset($this->translator->trans('Elevation data for different algorithms/thresholds (based on original data)'));
        $Fieldset->setId('table-with-original-data');
        $Fieldset->setCollapsed();
        $Fieldset->setHtmlCode($this->getDifferentAlgorithmsFor($this->Context->route()->elevationsOriginal()));
        $Fieldset->display();
    }

    protected function getDifferentAlgorithmsFor(array $array): string
    {
        $Method = new ElevationMethod($this->translator);
        $Calculator = new Calculation\Elevation\Calculator($array, translator: $this->translator);
        $TresholdRange = range(1, 10);
        $Algorithms = [
            [ElevationMethod::NONE, false],
            [ElevationMethod::THRESHOLD, true],
            [ElevationMethod::DOUGLAS_PEUCKER, true],
            // array(ElevationMethod::REUMANN_WITKAM, false)
        ];

        $Code = '<table class="fullwidth zebra-style small">';
        $Code .= '<thead>';
        $Code .= '<tr><th class="r">' . $this->translator->trans('Threshold') . ':</th>';
        foreach ($TresholdRange as $t) {
            $Code .= '<th>' . $t . '</th>';
        }

        $Code .= '</tr>';
        $Code .= '</thead>';
        $Code .= '<tbody>';

        foreach ($Algorithms as $Algorithm) {
            $Method->set($Algorithm[0]);
            $Calculator->setMethod($Method);
            $Code .= '<tr><td class="b">' . $Method->valueAsLongString() . '</td>';

            if ($Algorithm[1]) {
                foreach ($TresholdRange as $t) {
                    $highlight = (Configuration::ActivityView($this->translator)->elevationMinDiff() == $t) && (Configuration::ActivityView($this->translator)->elevationMethod()->value() == $Algorithm[0]) ? ' highlight' : '';
                    $Calculator->setThreshold($t);
                    $Calculator->calculate();
                    $Code .= '<td class="r' . $highlight . '">' . Elevation::format($Calculator->totalElevation()) . '</td>';
                }
            } else {
                $Calculator->calculate();
                $Code .= '<td class="c' . (Configuration::ActivityView($this->translator)->elevationMethod()->value() == $Algorithm[0] ? ' highlight' : '') . '" colspan="' . count($TresholdRange) . '">' . Elevation::format($Calculator->totalElevation()) . '</td>';
            }

            $Code .= '</tr>';
        }

        $Code .= '</tbody>';

        return $Code . '</table>';
    }

    protected function displayElevationCorrection()
    {
        $Url = new Runalyze\View\Activity\Linker($this->Context->activity(), $this->translator)->urlToElevationCorrection();
        $Fieldset = new FormularFieldset($this->translator->trans('Elevation correction'));
        $Links = [];

        if ($this->Context->route()->elevationsCorrected()) {
            $textInfo = $this->translator->trans('Elevation data has been corrected.') . ($this->Context->route()->elevationsSource() !== '' ? ' (' . $this->Context->route()->elevationsSource() . ')' : '');
            $rawLinks = $this->getLinksForCorrectionStrategies();
        } else {
            $textInfo = $this->translator->trans('Elevation data has not been corrected.');
            $rawLinks = [
                '' => $this->translator->trans('correct now'),
            ];
        }

        // #TSC add info about barometric device
        if ($this->Context->route()->altitudeBarometric()) {
            $textInfo .= '&nbsp;&nbsp;Die Orginal Höhendaten basieren auf einer barometrischen Messung.';
        }

        foreach ($rawLinks as $urlAppendix => $text) {
            $Links[] = '<a class="ajax" target="gps-results" href="' . $Url . $urlAppendix . '"><strong>&raquo; ' . $text . '</strong></a>';
        }

        $Fieldset->setHtmlCode(
            '<p class="info block" id="gps-results">' . $textInfo . '</p>
            <p class="info block">' . implode('<br>', $Links) . '</p>'
        );

        $Fieldset->display();
    }

    /**
     * @return array<string, string>
     */
    protected function getLinksForCorrectionStrategies(): array
    {
        return [
            '?strategy=GeoTIFF' => sprintf($this->translator->trans('correct again using %s'), $this->translator->trans('srtm files')),
            '?strategy=Geonames' => sprintf($this->translator->trans('correct again using %s'), 'geonames.org'),
            '?strategy=GoogleMaps' => sprintf($this->translator->trans('correct again using %s'), 'maps.google.com'),
            '?strategy=none' => $this->translator->trans('remove corrected elevation data'),
        ];
    }

    protected function displayPlot()
    {
        $Plot = new Runalyze\View\Activity\Plot\ElevationAlgorithms($this->Context, $this->translator);

        echo '<fieldset>';
        echo '<legend>' . $this->translator->trans('Compare algorithms') . '</legend>';
        echo '<div id="plot-' . $Plot->getKey() . '" class="plot-container">';
        $Plot->display();
        echo '</div>';
        echo '</fieldset>';
    }

    /**
     * Display elevation correction
     */
    protected function displayInformation()
    {
        $Fieldset = new FormularFieldset($this->translator->trans('Note for elevation data'));
        $Fieldset->setId('general-information');
        $Fieldset->setCollapsed();
        $Fieldset->addInfo(
            $this->translator->trans('The calculation of elevation data is very difficult - there is not one single solution. '
                    . 'Bad gps data can be corrected via srtm-data but these are only available in a 90x90m grid and not always perfectly accurate. '
                    . 'In addition, every platform uses another algorithm to determine the elevation value (for up-/downwards). '
                    . 'We give you therefore the possibility to choose algorithm and threshold such that the values fit your experience.')
        );

        $Fieldset->display();
    }

    protected function displayNoRouteAvailable()
    {
        $Fieldset = new FormularFieldset($this->translator->trans('Problem'));
        $Fieldset->setId('problem');
        $Fieldset->addError(
            $this->translator->trans('No elevation data available.')
        );

        $Fieldset->display();
    }
}
