import { connectRangeSelection, connectRouteMarker } from './activity-interactions.mjs';
import { themeColor } from './theme.mjs';

export function downloadChart(element, chart) {
    const link = element.ownerDocument.createElement('a');
    link.download = (element.id || 'plot') + '.png';
    link.href = chart.getDataURL({ type: 'png', backgroundColor: themeColor(element, 'base-100'), pixelRatio: 2 });
    link.click();
}

export function connectChartControls(element, chart, specification, {
    download = downloadChart,
    onError = error => console.error(error),
    getLeaflet
} = {}) {
    const frame = element.closest('[data-runalyze-chart-frame]');
    const toolbar = frame?.querySelector('[data-runalyze-chart-toolbar]');
    if (!toolbar) {
        return () => {};
    }

    const document = element.ownerDocument;
    const controller = new AbortController();
    const events = { signal: controller.signal };
    const status = toolbar.querySelector('[data-runalyze-chart-status]');
    const fullscreen = toolbar.querySelector('[data-runalyze-chart-action="fullscreen"]');
    const save = toolbar.querySelector('[data-runalyze-chart-action="save"]');
    const legend = toolbar.querySelector('[data-runalyze-chart-action="legend"]');
    const crosshair = toolbar.querySelector('[data-runalyze-chart-action="crosshair"]');
    const annotations = toolbar.querySelector('[data-runalyze-chart-action="annotations"]');

    function report(error) {
        if (!controller.signal.aborted) {
            status.hidden = false;
            onError(error);
        }
    }

    function perform(action) {
        status.hidden = true;
        try {
            Promise.resolve(action()).catch(report);
        } catch (error) {
            report(error);
        }
    }

    function updateFullscreen() {
        fullscreen.setAttribute('aria-pressed', String(document.fullscreenElement === frame));
    }

    fullscreen.disabled = !document.fullscreenEnabled || typeof frame.requestFullscreen !== 'function';
    fullscreen.addEventListener('click', () => perform(() => document.fullscreenElement === frame
        ? document.exitFullscreen() : frame.requestFullscreen()), events);
    document.addEventListener('fullscreenchange', updateFullscreen, events);
    updateFullscreen();

    save.addEventListener('click', () => perform(() => download(element, chart)), events);

    const legendCount = specification.series.filter(series => series.auxiliary !== true).length;
    let showLegend = specification.showLegend !== false && legendCount > 1;
    legend.hidden = legendCount <= 1;
    legend.setAttribute('aria-pressed', String(showLegend));
    legend.addEventListener('click', () => perform(() => {
        const next = !showLegend;
        chart.setOption({ legend: { show: next }, grid: { top: next ? 26 : 8 } });
        showLegend = next;
        legend.setAttribute('aria-pressed', String(showLegend));
    }), events);

    const marker = connectRouteMarker(element, chart, specification, { getLeaflet });
    const disconnectSelection = connectRangeSelection(element, chart, specification, frame, events);
    let showCrosshair = specification.crosshair !== false;
    crosshair.hidden = specification.series.every(series => series.type === 'bar');
    crosshair.setAttribute('aria-pressed', String(showCrosshair));
    crosshair.addEventListener('click', () => perform(() => {
        const next = !showCrosshair;
        chart.setOption({ tooltip: { show: next, axisPointer: { type: next ? 'line' : 'none' } } });
        if (!next) {
            chart.dispatchAction({ type: 'hideTip' });
            chart.dispatchAction({ type: 'updateAxisPointer', currTrigger: 'leave' });
        }
        marker.setEnabled?.(next);
        showCrosshair = next;
        crosshair.setAttribute('aria-pressed', String(showCrosshair));
    }), events);

    const annotatedSeries = chart.getOption().series
        .filter(series => series.markPoint?.data?.length)
        .map(series => ({ name: series.name, data: series.markPoint.data }));
    let showAnnotations = true;
    annotations.hidden = annotatedSeries.length === 0;
    annotations.setAttribute('aria-pressed', 'true');
    annotations.addEventListener('click', () => perform(() => {
        const next = !showAnnotations;
        chart.setOption({
            series: annotatedSeries.map(series => ({
                name: series.name,
                markPoint: { data: next ? series.data : [] }
            }))
        });
        showAnnotations = next;
        annotations.setAttribute('aria-pressed', String(showAnnotations));
    }), events);

    toolbar.hidden = false;

    return () => {
        controller.abort();
        disconnectSelection();
        marker.dispose();
        toolbar.hidden = true;
        status.hidden = true;
        if (document.fullscreenElement === frame) {
            document.exitFullscreen().catch(onError);
        }
    };
}
