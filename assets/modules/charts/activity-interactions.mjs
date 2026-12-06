import { distanceAtTime, summarizeChartRange } from './activity-data.mjs';
import { formatChartValue } from './specification.mjs';

export function connectRangeSelection(element, chart, specification, frame, events) {
    const button = frame.querySelector('[data-runalyze-chart-action="selection"]');
    const summary = frame.querySelector('[data-runalyze-chart-summary]');
    const allowed = specification.selection === true && specification.zoom !== true
        && specification.xAxis.type !== 'category'
        && specification.series.some(series => series.type !== 'bar');
    if (!button || !summary) {
        return () => {};
    }
    button.hidden = !allowed;
    if (!allowed) {
        return () => {};
    }

    let enabled = false;
    let range = null;

    function clear() {
        range = null;
        summary.replaceChildren();
        summary.hidden = true;
    }

    function render() {
        if (!range) {
            clear();
            return;
        }

        const document = element.ownerDocument;
        const [from, to] = range;
        const title = document.createElement('strong');
        title.textContent = formatChartValue(from, specification.xAxis.formatter) + ' – '
            + formatChartValue(to, specification.xAxis.formatter);
        const selected = chart.getOption().legend?.[0]?.selected ?? {};
        const values = summarizeChartRange(specification, from, to, selected);
        const list = document.createElement('span');
        list.textContent = values.map(value => value.name + ': Ø ' + value.formatted).join(' · ');
        summary.replaceChildren(title, list);
        summary.hidden = false;
    }

    function onBrushEnd(event) {
        if (!enabled) {
            return;
        }
        const coordinates = event.areas?.[0]?.coordRange;
        if (!Array.isArray(coordinates) || coordinates.length !== 2 || !coordinates.every(Number.isFinite)) {
            clear();
            return;
        }
        range = [Math.min(...coordinates), Math.max(...coordinates)];
        render();
    }

    function onBrush(event) {
        if (!event.areas?.length) {
            clear();
        }
    }

    function onLegendChange() {
        if (range) {
            render();
        }
    }

    function setEnabled(next) {
        enabled = next;
        button.setAttribute('aria-pressed', String(enabled));
        chart.dispatchAction({
            type: 'takeGlobalCursor',
            key: 'brush',
            brushOption: { brushType: enabled ? 'lineX' : false, brushMode: 'single' }
        });
        if (!enabled) {
            chart.dispatchAction({ type: 'brush', areas: [] });
            clear();
        }
    }

    button.setAttribute('aria-pressed', 'false');
    button.addEventListener('click', () => setEnabled(!enabled), events);
    chart.on('brushEnd', onBrushEnd);
    chart.on('brush', onBrush);
    chart.on('legendselectchanged', onLegendChange);

    return () => {
        chart.off('brushEnd', onBrushEnd);
        chart.off('brush', onBrush);
        chart.off('legendselectchanged', onLegendChange);
        clear();
        button.setAttribute('aria-pressed', 'false');
    };
}

export function connectRouteMarker(element, chart, specification, {
    getLeaflet = () => globalThis.RunalyzeLeaflet
} = {}) {
    const route = specification.route;
    if (!route || !Number.isInteger(route.activityId) || route.activityId <= 0
        || !['time', 'distance'].includes(route.mode)) {
        return { clear() {}, dispose() {} };
    }

    const zr = chart.getZr();
    let activeMap = null;
    let enabled = specification.crosshair !== false;

    function currentMap() {
        const leaflet = getLeaflet();
        const map = leaflet?.map?.();
        const container = element.ownerDocument.getElementById('map-' + route.activityId);
        return container && map?.getContainer?.() === container && leaflet.Routes
            ? { map, routes: leaflet.Routes } : null;
    }

    function clear() {
        const current = currentMap();
        if (activeMap && current?.map === activeMap) {
            current.routes.unsetPosMarker();
        }
        activeMap = null;
    }

    function move(event) {
        const pixel = [event.offsetX, event.offsetY];
        const current = currentMap();
        if (!enabled || !current || !chart.containPixel({ gridIndex: 0 }, pixel)) {
            clear();
            return;
        }

        const x = chart.convertFromPixel({ xAxisIndex: 0 }, pixel[0]);
        const distance = route.mode === 'time'
            ? distanceAtTime(route.distanceByTime ?? [], x) : x;
        if (!Number.isFinite(distance) || distance < 0) {
            clear();
            return;
        }

        current.routes.movePosMarker(distance);
        activeMap = current.map;
    }

    function setEnabled(next) {
        enabled = next;
        if (!enabled) {
            clear();
        }
    }

    zr.on('mousemove', move);
    zr.on('globalout', clear);

    return {
        clear,
        setEnabled,
        dispose() {
            zr.off('mousemove', move);
            zr.off('globalout', clear);
            clear();
        }
    };
}
