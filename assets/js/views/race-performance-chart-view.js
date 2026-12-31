/*global Runalyze*/
import * as d3 from '../../modules/charts/d3-runtime.mjs';
import { drawBestResultAnnotation } from '../../modules/charts/race-performance-annotation.mjs';
import { createD3Plot } from '../../modules/charts/d3-plot.mjs';
import { prepareRaceResults, bestRacePerDistance, prepareAgeStandards, filterRaceResults, closestRaceDistance } from '../../modules/charts/race-performance-data.mjs';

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

    var secondsToString = Runalyze.Formatter.formatRaceDuration;
    var distanceToString = function(d) {
        // TODO: read 'is_track'
        return Runalyze.Formatter.formatRaceDistance(d, d <= 3.0);
    };
    var isPb = function(d) {
        return d.isPb;
    };
    var isNotPb = function(d) {
        return !d.isPb;
    };
    var wrapText = function(w, p) {
        p = p || 0;
        return function() {
        var self = d3.select(this),
            textLength = self.node().getComputedTextLength(),
            text = self.text();
        while (textLength > (w - 2 * p) && text.length > 0) {
            text = text.slice(0, -1);
            self.text(text + '\u2026');
            textLength = self.node().getComputedTextLength();
        }
        };
    };

    try {
        const allRaces = prepareRaceResults(raceData, options.sportId, options.mainDistances);
        const ageStandards = prepareAgeStandards(options);
        let visibleRaces = [];
        let currentRaceFixed = false;
        let currentHoverRace = false;
        var plot = createD3Plot(d3, allRaces);
        // The labels keep their size, because the chart is drawn for the available width.
        const width = Math.max(plotElement.clientWidth, 280) || 800;
        plot.margin({left: 40});
        plot.size(width, 400);
        plot.xValue = function(d) { return d.distance; };
        plot.yValue = function(d) { return d.pace; };
        plot.xScale = d3.scaleLog().base(10).range([0, plot.width()]);
        plot.yScale = d3.scaleLinear().range([plot.height(), 0]);
        plot.select(plotElement);
        const { width: { baseVal: { value: svgWidth } }, height: { baseVal: { value: svgHeight } } } = plotElement.querySelector('svg');
        plotElement.querySelector('svg').setAttribute('viewBox', `0 0 ${svgWidth} ${svgHeight}`);
        plot.xAxis.tickFormat(distanceToString);
        var drawCircles = function(d, c) {
            plot.drawCircles(d, c)
                .on('mouseover', function(event, d) { currentHoverRace = d; })
                .on('click', function(event, d) {
                    currentRaceFixed = false;
                    currentHoverRace = d;
                    plot.svg().selectAll('circle.clicked').classed('clicked', false);
                    showCrossbar.call(plot.plotArea().node(), event);
                    d3.select(this).classed('clicked', true);
                    currentRaceFixed = true;
                    event.stopPropagation();
                })
                .on('mouseout', function() { currentHoverRace = false; })
                .attr("class", function(d) { return d.date ? "year-" + d.date.getFullYear() : ""; });
        };

        plot.svg().on('click', function() { plot.svg().selectAll("circle.clicked").classed("clicked", false); currentRaceFixed = false; });

        var drawPlot = function (wr, yunit) {
            let d;
            var isPace = yunit == "pace";
            var isAgeGrade = yunit == "agegrade";
            var isVo2max = yunit == "vo2max";
            var ageStandardData = ageStandards;

            plot.gridArea().selectAll(':not(.plot-area)').remove();
            plot.plotArea().selectAll('*').remove();
            plot.axesArea().selectAll('*').remove();
            plotElement.querySelector('.no-data-message')?.remove();

            d = filterRaceResults(allRaces, yunit, gui.showOnlyPb.checked, wr, ageStandards);
            visibleRaces = d;
            currentHoverRace = false;
            currentRaceFixed = false;
            plot.tooltip = null;
            if (isVo2max) {
                ageStandardData = ageStandardData.filter(race => Number.isFinite(race.vo2maxByTime));
            }

            if (d.length === 0) {
                showMessage(options.noDataMessage);
                return;
            }

            if (isPace) {
                plot.yValue = function(d) { return d.pace; };
                plot.yScale.domain([d3.max(d, plot.yValue), wr ? Math.min(90, d3.min(d, plot.yValue)) : d3.min(d, plot.yValue)]).nice();
                plot.yMap = function(d) { return plot.yScale(plot.yValue(d)); };
                plot.yAxis = d3.axisLeft().scale(plot.yScale);
                plot.yAxis.tickFormat(function(d) {
                    return Runalyze.Formatter.formatPace(d, 0, 'short');
                });
            } else if (isAgeGrade) {
                plot.yValue = function(d) { return d.ageGrade; };
                plot.yScale.domain([0.9 * d3.min(d, plot.yValue), d3.max(d, plot.yValue) * 1.1]).nice();
                plot.yMap = function(d) { return plot.yScale(plot.yValue(d)); };
                plot.yAxis = d3.axisLeft().scale(plot.yScale);
                plot.yAxis.tickFormat(function(d) { return (100 * d).toFixed(0) + "%"; });
            } else if (isVo2max) {
                plot.yValue = function(d) { return d.vo2maxByTime; };
                plot.yScale.domain([0.9 * d3.min(d, plot.yValue), Math.max(wr && ageStandardData.length ? d3.max(ageStandardData, plot.yValue) : 0, d3.max(d, plot.yValue)) * 1.1]).nice();
                plot.yMap = function(d) { return plot.yScale(plot.yValue(d)); };
                plot.yAxis = d3.axisLeft().scale(plot.yScale);
                plot.yAxis.tickFormat(function(d) { return d.toFixed(1); });
            }

            var minDistance = d3.min(d, plot.xValue);
            var maxDistance = d3.max(d, plot.xValue);
            plot.xAxis.tickValues(options.mainDistanceTicks.filter(function(d) { return d >= minDistance && d <= maxDistance; }));
            plot.xScale.domain([0.9 * d3.min(d, plot.xValue), d3.max(d, plot.xValue) * 1.1]);

            plot.drawAxes();
            plot.drawXGrid(5);
            plot.drawYGrid();

            plot.drawLine(d.filter(isPb), "pb-main-distances", d3.curveCatmullRom);

            if (wr && !isAgeGrade) plot.drawLine(ageStandardData, "age-standards", d3.curveCatmullRom);

            if (isAgeGrade || isVo2max) {
                var bestValue = d3.max(d, plot.yValue);
                var bestResult = d.filter(function(d) { return (isAgeGrade ? d.ageGrade : d.vo2maxByTime) == bestValue; })[0];

                if (bestResult) {
                    drawBestResultAnnotation(plot.plotArea().node(), {
                        x: plot.xMap(bestResult),
                        y: plot.yMap(bestResult),
                        width: plot.width(),
                        title: options.labels.bestResult + ": " + (isAgeGrade ? (100 * bestValue).toFixed(1) + "%" : bestValue.toFixed(1)),
                        label: distanceToString(bestResult.distance) + ": " + secondsToString(bestResult.duration)
                    });

                    // TODO: it'd be great to see the "potential" for each distance, i.e. what's the time at the 'best result'-line?
                }
            }

            if (isVo2max) {
                // TODO: dashed line for current shape
                // - dy for annotation should depend on shape < or > best
                // - how to show prognosis for a distance? additional tooltip at that line?
            }

            drawCircles(d.filter(isNotPb), "race other-races");
            drawCircles(d.filter(isPb), "race pb-main-distances");
            if (wr && !isAgeGrade) drawCircles(ageStandardData, "age-standards");

            currentRaceFixed = false;

            plot.tooltip = {};
            plot.tooltip.area = plot.plotArea().append("g").attr("class", "tooltip-area");
            plot.tooltip.cross = plot.tooltip.area.append("g").attr("id", "crossbar").style("display", "none");
            plot.tooltip.crossLine = plot.tooltip.cross.append("line").attr("class", "crossbar").attr("x1", 0).attr("x2", 0).attr("y1", 0).attr("y2", plot.height());
            plot.tooltip.crossText = plot.tooltip.cross.append("text").attr("class", "crossbar-text").attr("x", 0).attr("y", 15).attr("text-anchor", "left");
            plot.tooltip.box = plot.tooltip.area.append("g").attr("id", "crossbar-info").style("display", "none");
            plot.tooltip.box.append("rect").attr("x", 0).attr("y", 20).attr("width", 150).attr("height", 90);
            plot.tooltip.infoName = plot.tooltip.box.append("text").attr("class", "crossbar-info-event").attr("x", 10).attr("y", 36).append("tspan").attr("class", "title");
            plot.tooltip.infoDate = plot.tooltip.box.append("text").attr("class", "crossbar-info-date").attr("x", 10).attr("y", 52);
            plot.tooltip.infoDate.append("tspan").attr("class", "label").text(options.labels.date + ": ");
            plot.tooltip.infoDateValue = plot.tooltip.infoDate.append("tspan").attr("class", "value");
            plot.tooltip.infoResult = plot.tooltip.box.append("text").attr("class", "crossbar-info-result").attr("x", 10).attr("y", 68);
            plot.tooltip.infoResult.append("tspan").attr("class", "label").text(options.labels.result + ": ");
            plot.tooltip.infoResultValue = plot.tooltip.infoResult.append("tspan").attr("class", "value");
            plot.tooltip.infoAG = plot.tooltip.box.append("text").attr("class", "crossbar-info-result").attr("x", 10).attr("y", 84);
            plot.tooltip.infoAG.append("tspan").attr("class", "label").text(options.labels.ageGrade + ": ");
            plot.tooltip.infoAGValue = plot.tooltip.infoAG.append("tspan").attr("class", "value");
            plot.tooltip.infoVO2max = plot.tooltip.box.append("text").attr("class", "crossbar-info-result").attr("x", 10).attr("y", 100);
            plot.tooltip.infoVO2max.append("tspan").attr("class", "label").text("VO2max: ");
            plot.tooltip.infoVO2maxValue = plot.tooltip.infoVO2max.append("tspan").attr("class", "value");
        };

        let currentYUnit;
        const updateYearSelection = () => {
            const year = gui.year.value;
            plotElement.classList.toggle('with-year-selection', year !== 'all');
            for (const circle of plotElement.querySelectorAll('circle')) {
                circle.classList.toggle('current-year', circle.classList.contains('year-' + year));
            }
        };
        const redraw = () => {
            currentYUnit = gui.value.value;
            drawPlot(gui.showAgeStandard.checked, currentYUnit);
            updateYearSelection();
        };

        redraw();

        var showCrossbar = function(event) {
            if (currentRaceFixed || !plot.tooltip) {
                return;
            }

            var pos = d3.pointer(event, this);
            const candidates = currentYUnit === 'pace'
                ? [...new Set(visibleRaces.map(race => race.distance))]
                : options.mainDistances;
            const dist = currentHoverRace ? currentHoverRace.distance
                : closestRaceDistance(plot.xScale.invert(pos[0]), candidates);
            const x = plot.xScale(dist);
            const orientationLeft = x + 160 > plot.width();
            const pbRace = currentHoverRace || bestRacePerDistance(visibleRaces)
                .find(race => race.distance === dist);

            if (!pbRace || !Number.isFinite(x)) {
                plot.tooltip.cross.style("display", "none");
                plot.tooltip.box.style("display", "none");
                return;
            }
            plot.tooltip.cross.style("display", "initial");
            plot.tooltip.crossLine.attr("x1", x + .5).attr("x2", x + .5);
            plot.tooltip.crossText.attr("x", orientationLeft ? x - 10 : x + 10).text(distanceToString(dist)).attr("text-anchor", orientationLeft ? "end" : "start");
            plot.tooltip.box.style("display", "initial").attr("transform", "translate("+ (orientationLeft ? x - 160 : x + 10) +",0)");
            plot.tooltip.infoName.text(pbRace.name).each(wrapText(150, 10));
            plot.tooltip.infoDateValue.text(Runalyze.Formatter.formatDate(pbRace.date));
            plot.tooltip.infoResultValue.text(secondsToString(pbRace.duration));
            plot.tooltip.infoAGValue.text(isNaN(pbRace.ageGrade) ? "-" : (100 * pbRace.ageGrade).toFixed(1) + "%");
            plot.tooltip.infoVO2maxValue.text(isNaN(pbRace.vo2maxByTime) ? "-" : pbRace.vo2maxByTime.toFixed(1));
        };

        plot.gridArea()
            .on('mouseover', showCrossbar)
            .on('mousemove', showCrossbar)
            .on('mouseout', function() { if (currentRaceFixed || !plot.tooltip) return; plot.tooltip.cross.style("display", "none"); plot.tooltip.box.style("display", "none"); });
        plot.plotArea()
            .on('mouseover', showCrossbar)
            .on('mousemove', showCrossbar)
            .on('mouseout', function() { if (currentRaceFixed || !plot.tooltip) return; plot.tooltip.cross.style("display", "none"); plot.tooltip.box.style("display", "none"); });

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
