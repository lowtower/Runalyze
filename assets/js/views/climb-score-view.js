import * as d3 from '../../modules/charts/d3-runtime.mjs';
import { secondsToString } from '../../modules/common.mjs';
import { prepareClimbProfile, climbDuration, climbProfileSegments } from '../../modules/charts/climb-profile.mjs';
import { createD3Plot } from '../../modules/charts/d3-plot.mjs';
import { createClimbUnitSystem } from '../../modules/charts/climb-units.mjs';
import { calculateClimbScore } from '../../modules/charts/climb-score.mjs';

const plotHeight = 200;

function plotWidth(element) {
    return Math.max(element.clientWidth, 280) || 690;
}

export function renderClimbScore(stream, units, errorMessage, root = document) {
    const unitSystem = createClimbUnitSystem(units);
    const plotElement = root.querySelector('[id="hill-score-elevation-plot"]');
    const showError = element => {
        const message = document.createElement('p');
        message.className = 'p-1.5 text-muted';
        message.textContent = errorMessage;
        element.replaceChildren(message);
        element.classList.remove('loading');
    };
    let profile;
    try {
        profile = prepareClimbProfile(stream, unitSystem.transformer.distance, unitSystem.transformer.elevation);
    } catch (error) {
        console.error(error);
        showError(plotElement);
        return;
    }
    const { raw: untransformedData, display: data, times } = profile;
    const score = calculateClimbScore(untransformedData);
    const hillScore = score.totalScore.weightedSumClimbs;

    const progress = root.querySelector('[id="hill-score-progress"]');
    progress.style.setProperty('--d-value', String(Math.min(100, hillScore * 10)));
    progress.setAttribute('aria-valuenow', hillScore.toFixed(1));
    progress.textContent = hillScore.toFixed(1);

    root.querySelector('[data-climb-hilly]').textContent = score.percentageHilly.toFixed(0) + ' %';
    root.querySelector('[data-climb-flat]').textContent = score.percentageFlat.toFixed(0) + ' %';
    root.querySelector('[data-climb-ratio]').value = score.percentageHilly;

    const list = root.querySelector('[id="climb-list"]');
    const template = root.querySelector('template[data-climb-template]');
    const climbMark = index => plotElement.querySelectorAll('.climb')[index];
    const { formatter, transformer } = unitSystem;

    const renderProfile = (element, climb) => {
        try {
            const climbData = data.slice(climb.indexStart, climb.indexEnd + 1)
                .map(point => [point[0] - data[climb.indexStart][0], point[1]]);
            const segments = climbProfileSegments(
                untransformedData.slice(climb.indexStart, climb.indexEnd + 1), climbData);
            const plot = createD3Plot(d3, climbData).size(plotWidth(element), plotHeight);
            plot.yValue = d => d[1];
            const [low, high] = d3.extent(climbData, plot.yValue);
            plot.yScale = d3.scaleLinear().range([plotHeight, 0]).domain([low - 0.1 * (high - low), high]).nice();
            plot.select(element);
            plot.xAxis.tickFormat(formatter.distance).ticks(5);
            plot.yAxis.tickFormat(formatter.elevation).ticks(6);
            plot.drawAxes();
            plot.drawYGrid(6);

            for (const { points, grade, alpha, showLabel } of segments) {
                plot.plotArea().append('path')
                    .datum(points)
                    .attr('class', 'area climb-gradient')
                    .attr('fill-opacity', alpha)
                    .attr('d', d3.area().x(plot.xMap).y0(plotHeight).y1(plot.yMap));
                plot.plotArea().append('path')
                    .attr('class', 'climb-gradient-line')
                    .attr('d', d3.line().x(plot.xMap).y(plot.yMap)(points));
                if (showLabel) {
                    plot.plotArea().append('text')
                        .attr('class', 'c')
                        .attr('x', plot.xMap([(points[points.length - 1][0] + points[0][0]) / 2, 0]))
                        .attr('y', plotHeight - 5)
                        .text(grade.toFixed(1) + '%');
                }
            }
        } catch (error) {
            console.error(error);
            showError(element);
        }
    };

    const rows = score.climbs.map((climb, index) => {
        const duration = climbDuration(times, climb);
        const values = {
            start: formatter.distance(transformer.distance(climb.distanceStart)),
            elevation: formatter.elevation(transformer.elevation(climb.elevation / 1000)),
            length: formatter.distance(transformer.distance(climb.distance)),
            gradient: climb.gradient.toFixed(1) + ' %',
            category: climb.category,
            fiets: climb.scoreFietsSum.toFixed(1),
            duration: duration === null ? '-' : secondsToString(duration, true),
            pace: duration === null ? '-' : formatter.pace(transformer.pace(duration / climb.distance)),
            vertical_pace: duration === null ? '-' : formatter.elevation(transformer.elevation(climb.elevation / (duration / 3600) / 1000)) + '/h'
        };
        const row = template.content.firstElementChild.cloneNode(true);
        for (const element of row.querySelectorAll('[data-climb-value]')) {
            element.textContent = values[element.dataset.climbValue];
        }
        const details = row.querySelector('details');
        const profileElement = row.querySelector('[data-climb-profile]');
        details.addEventListener('toggle', () => {
            climbMark(index)?.classList.toggle('clicked', details.open);
            if (details.open && !profileElement.hasChildNodes()) {
                renderProfile(profileElement, climb);
            }
        });
        row.addEventListener('mouseenter', () => climbMark(index)?.classList.add('hover'));
        row.addEventListener('mouseleave', () => climbMark(index)?.classList.remove('hover'));
        return row;
    });
    list.replaceChildren(...rows);
    root.querySelector('[data-climb-empty]').hidden = rows.length > 0;

    try {
        const plot = createD3Plot(d3, data).size(plotWidth(plotElement), plotHeight);
        plot.yValue = d => d[1];

        const [low, high] = d3.extent(data, plot.yValue);
        const margin = 0.2 * (high - low);
        plot.yScale = d3.scaleLinear().range([plotHeight, 0]).domain([Math.max(Math.min(0, low), low - margin), high + margin]).nice();
        plot.select(plotElement);

        plot.xAxis.tickFormat(formatter.distance).ticks(5);
        plot.yAxis.tickFormat(formatter.elevation).ticks(6);

        plot.drawAxes();
        plot.drawYGrid(6);
        plot.drawArea(data, 'elevation');

        const climbArea = plot.svg().append('g');

        score.climbs.forEach((climb, index) => {
            const start = data[climb.indexStart];
            const end = data[climb.indexEnd];
            const group = climbArea.append('g').attr('class', 'climb');
            const badge = group.append('g').attr('class', 'climb-badge')
                .attr('transform', 'translate(' + plot.xMap(end) + ',' + (plot.yMap(end) - 10) + ')');

            badge.append('circle').attr('r', '7');
            badge.append('text').text(climb.category);

            group.append('path').attr('class', 'climb-profile')
                .datum(data.slice(climb.indexStart, climb.indexEnd + 1))
                .attr('d', d3.area().x(plot.xMap).y0(plotHeight).y1(plot.yMap));

            for (const [name, point] of [['climb-start', start], ['climb-end', end]]) {
                group.append('line').attr('class', name)
                    .attr('x1', plot.xMap(point)).attr('x2', plot.xMap(point))
                    .attr('y1', plotHeight).attr('y2', plot.yMap(point));
            }

            group.on('mouseover', () => rows[index].classList.add('outline', 'outline-primary'));
            group.on('mouseout', () => rows[index].classList.remove('outline', 'outline-primary'));
        });
    } catch (error) {
        console.error(error);
        showError(plotElement);
    } finally {
        plotElement.classList.remove('loading');
    }
}
