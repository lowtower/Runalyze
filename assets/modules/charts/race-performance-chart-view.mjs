import { createFormatter } from '../formatter.mjs';
import * as d3 from './d3-runtime.mjs';
import { drawBestResultAnnotation } from './race-performance-annotation.mjs';
import { createD3Plot } from './d3-plot.mjs';
import { prepareRaceResults, bestRacePerDistance, prepareAgeStandards, filterRaceResults, closestRaceDistance } from './race-performance-data.mjs';

export function renderRacePerformance(root, raceData, options) {
    const plotElement = root.querySelector('[data-runalyze-race-plot]');
    const gui = {
        value: root.querySelector('[data-runalyze-race-value]'),
        showOnlyPb: root.querySelector('[data-runalyze-race-pb]'),
        showAgeStandard: root.querySelector('[data-runalyze-race-standard]'),
        year: root.querySelector('[data-runalyze-race-year]')
    };
    const showMessage = message => {
        const paragraph = document.createElement('p');
        paragraph.className = 'no-data-message p-1.5 text-muted';
        paragraph.textContent = message;
        plotElement.append(paragraph);
    };

    const formatter = createFormatter();
    const secondsToString = formatter.formatRaceDuration;
    const distanceToString = distance => formatter.formatRaceDistance(distance, distance <= 3);
    const isPb = race => race.isPb;
    const plotWidth = () => Math.max(plotElement.clientWidth, 280);

    function fitLabels() {
        const labels = [...plotElement.querySelectorAll('.x.axis text')];
        if (labels.length < 2) return;

        // Measure once, then reserve space for the first and last distance.
        const bounds = labels.map(label => label.getBoundingClientRect());
        let right = bounds[0].right;
        const limit = bounds.at(-1).left;
        for (let i = 1; i < labels.length - 1; i++) {
            const box = bounds[i];
            const fits = box.left >= right + 5 && box.right + 5 <= limit;
            labels[i].style.visibility = fits ? '' : 'hidden';
            if (fits) right = box.right;
        }
    }

    try {
        const allRaces = prepareRaceResults(raceData, options.sportId, options.mainDistances);
        const ageStandards = prepareAgeStandards(options);
        let distances;
        let bestResults;
        let pinned;
        let points;
        let width = plotWidth();
        const plot = createD3Plot(d3, allRaces);
        plot.margin({left: 40});
        plot.size(width, 400);
        plot.xValue = race => race.distance;
        plot.xScale = d3.scaleLog().base(10).range([0, plot.width()]);
        plot.yScale = d3.scaleLinear().range([plot.height(), 0]);
        plot.select(plotElement);
        plot.xAxis.tickFormat(distanceToString);

        function clearPin() {
            pinned?.classList.remove('clicked');
            pinned?.setAttribute('aria-pressed', 'false');
            pinned = null;
            hideDetails();
        }

        function hideDetails() {
            if (pinned || !plot.tooltip) return;
            plot.tooltip.area.style('display', 'none');
        }

        function drawCircles(races, className) {
            plot.drawCircles(races, className)
                .attr('class', race => race.date ? 'year-' + race.date.getFullYear() : '')
                .attr('role', 'button')
                .attr('aria-pressed', 'false')
                .attr('aria-label', race => [race.name, formatter.formatDate(race.date), distanceToString(race.distance),
                    secondsToString(race.duration), plot.yAxis.tickFormat()(plot.yValue(race))].join(', '))
                .attr('tabindex', -1)
                .on('focus', function(event, race) {
                    plot.plotArea().select('circle[tabindex="0"]').attr('tabindex', -1);
                    this.setAttribute('tabindex', '0');
                    clearPin();
                    showDetails(race);
                })
                .on('blur', hideDetails)
                .on('click', function(event, race) {
                    event.stopPropagation();
                    const deselect = pinned === this;
                    clearPin();
                    if (deselect) return;
                    showDetails(race);
                    pinned = this;
                    this.classList.add('clicked');
                    this.setAttribute('aria-pressed', 'true');
                })
                .on('keydown', function(event) {
                    const index = points.indexOf(this);
                    switch (event.key) {
                        case 'Enter':
                        case ' ':
                            this.dispatchEvent(new MouseEvent('click', { bubbles: true }));
                            break;
                        case 'Escape': clearPin(); break;
                        case 'ArrowRight': points[index + 1]?.focus(); break;
                        case 'ArrowLeft': points[index - 1]?.focus(); break;
                        default: return;
                    }
                    event.preventDefault();
                });
        }

        d3.select(plotElement).on('click', clearPin);

        function drawPlot(compareStandards, mode) {
            const isPace = mode === "pace";
            const isAgeGrade = mode === "agegrade";
            const isVo2max = mode === "vo2max";
            let ageStandardData = ageStandards;

            plot.gridArea().selectAll(':not(.plot-area)').remove();
            plot.plotArea().selectAll('*').remove();
            plot.axesArea().selectAll('*').remove();
            plotElement.querySelector('.no-data-message')?.remove();

            const races = filterRaceResults(allRaces, mode, gui.showOnlyPb.checked, compareStandards, ageStandards);
            distances = isPace ? [...new Set(races.map(race => race.distance))] : options.mainDistances;
            bestResults = new Map(bestRacePerDistance(races).map(race => [race.distance, race]));
            pinned = null;
            points = [];
            plot.tooltip = null;
            if (isVo2max) {
                ageStandardData = ageStandardData.filter(race => Number.isFinite(race.vo2maxByTime));
            }

            if (races.length === 0) {
                showMessage(options.noDataMessage);
                return;
            }

            const metric = isPace ? 'pace' : isAgeGrade ? 'ageGrade' : 'vo2maxByTime';
            plot.yValue = race => race[metric];
            const [low, high] = d3.extent(races, plot.yValue);
            const upper = compareStandards && isVo2max ? Math.max(high, d3.max(ageStandardData, plot.yValue) ?? high) : high;
            plot.yScale.domain(isPace
                ? [high, compareStandards ? Math.min(90, low) : low]
                : [0.9 * low, upper * 1.1]).nice();
            plot.yMap = race => plot.yScale(plot.yValue(race));
            plot.yAxis = d3.axisLeft(plot.yScale).tickFormat(value => {
                if (isPace) return formatter.formatPace(value, 0, true);
                return isAgeGrade ? (100 * value).toFixed(0) + '%' : value.toFixed(1);
            });

            const [minDistance, maxDistance] = d3.extent(races, plot.xValue);
            plot.xAxis.tickValues(options.mainDistanceTicks.filter(value => value >= minDistance && value <= maxDistance));
            plot.xScale.domain([0.9 * minDistance, maxDistance * 1.1]);

            plot.drawAxes();
            fitLabels();
            plot.drawXGrid(5);
            plot.drawYGrid();

            plot.drawLine(races.filter(isPb), "pb-main-distances", d3.curveCatmullRom);

            if (compareStandards && !isAgeGrade) plot.drawLine(ageStandardData, "age-standards", d3.curveCatmullRom);

            if (isAgeGrade || isVo2max) {
                const bestValue = high;
                const bestResult = races.find(race => plot.yValue(race) === bestValue);

                if (bestResult) {
                    drawBestResultAnnotation(plot.plotArea().node(), {
                        x: plot.xMap(bestResult),
                        y: plot.yMap(bestResult),
                        width: plot.width(),
                        title: options.labels.bestResult + ": " + (isAgeGrade ? (100 * bestValue).toFixed(1) + "%" : bestValue.toFixed(1)),
                        label: distanceToString(bestResult.distance) + ": " + secondsToString(bestResult.duration)
                    });
                }
            }

            drawCircles(races.filter(race => !race.isPb), "race other-races");
            drawCircles(races.filter(isPb), "race pb-main-distances");
            if (compareStandards && !isAgeGrade) drawCircles(ageStandardData, "age-standards");

            points = plot.plotArea().selectAll('circle[role="button"]').nodes()
                .filter(point => {
                    const x = Number(point.getAttribute('cx'));
                    const y = Number(point.getAttribute('cy'));
                    return x >= 0 && x <= plot.width() && y >= 0 && y <= plot.height();
                })
                .sort((a, b) => Number(a.getAttribute('cx')) - Number(b.getAttribute('cx')));
            points[0]?.setAttribute('tabindex', '0');

            const area = plot.plotArea().append('g').attr('class', 'tooltip-area').style('display', 'none')
                .attr('pointer-events', 'none').attr('aria-hidden', 'true');
            const cross = area.append('g').attr('id', 'crossbar');
            cross.append('line').attr('class', 'crossbar').attr('y2', plot.height());
            const distance = cross.append('text').attr('class', 'crossbar-text').attr('y', 15);
            const box = area.append('g').attr('id', 'crossbar-info');
            box.append('rect').attr('y', 20).attr('width', 150).attr('height', 90);
            const line = (y, label) => {
                const text = box.append('text').attr('x', 10).attr('y', y);
                if (label) text.append('tspan').text(label + ': ');
                return text.append('tspan').attr('class', label ? 'value' : 'title');
            };
            plot.tooltip = {
                area, cross, distance, box, title: line(36), date: line(52, options.labels.date),
                result: line(68, options.labels.result), grade: line(84, options.labels.ageGrade), vo2: line(100, 'VO2max')
            };
        }

        const updateYearSelection = () => {
            const year = gui.year.value;
            plotElement.classList.toggle('with-year-selection', year !== 'all');
            for (const circle of plotElement.querySelectorAll('circle')) {
                circle.classList.toggle('current-year', circle.classList.contains('year-' + year));
            }
        };
        const redraw = () => {
            drawPlot(gui.showAgeStandard.checked, gui.value.value);
            updateYearSelection();
        };

        function showDetails(race) {
            const tip = plot.tooltip;
            if (!tip || pinned) return;
            if (!race) {
                hideDetails();
                return;
            }
            if (tip.race === race && !tip.area.node().style.display) return;
            tip.race = race;
            const x = plot.xMap(race);
            const left = x + 160 > plot.width();
            tip.area.style('display', null);
            tip.cross.attr('transform', 'translate(' + x + ',0)');
            tip.distance.attr('x', left ? -10 : 10).attr('text-anchor', left ? 'end' : 'start')
                .text(distanceToString(race.distance));
            tip.box.attr('transform', 'translate(' + Math.max(0, left ? x - 160 : x + 10) + ',0)');
            tip.title.text(race.name);
            if (tip.title.node().getComputedTextLength() > 130) {
                const letters = Array.from(race.name);
                let low = 0;
                let high = letters.length;
                while (low < high) {
                    const mid = Math.ceil((low + high) / 2);
                    tip.title.text(letters.slice(0, mid).join('') + '…');
                    if (tip.title.node().getComputedTextLength() <= 130) low = mid;
                    else high = mid - 1;
                }
                tip.title.text(letters.slice(0, low).join('') + '…');
            }
            tip.date.text(formatter.formatDate(race.date));
            tip.result.text(secondsToString(race.duration));
            tip.grade.text(Number.isFinite(race.ageGrade) ? (100 * race.ageGrade).toFixed(1) + '%' : '-');
            tip.vo2.text(Number.isFinite(race.vo2maxByTime) ? race.vo2maxByTime.toFixed(1) : '-');
        }

        redraw();
        plot.svg().on('mousemove mouseover', event => {
            if (pinned || !plot.tooltip) return;
            const point = event.target.closest('circle[role="button"]');
            const [x] = d3.pointer(event, plot.plotArea().node());
            showDetails(point ? d3.select(point).datum() : bestResults.get(closestRaceDistance(plot.xScale.invert(x), distances)));
        }).on('mouseleave', hideDetails);

        new ResizeObserver(() => {
            if (!plotElement.isConnected || width === plotWidth()) return;
            width = plotWidth();
            plot.width(width);
            redraw();
        }).observe(plotElement);
        document.fonts.ready.then(fitLabels);

        for (const control of [gui.value, gui.showOnlyPb, gui.showAgeStandard]) {
            control.addEventListener('change', redraw);
        }
        gui.year.addEventListener('change', updateYearSelection);
    } catch (error) {
        console.error(error);
        plotElement.replaceChildren();
        showMessage(options.errorMessage);
    } finally {
        plotElement.classList.remove('loading');
    }
}
