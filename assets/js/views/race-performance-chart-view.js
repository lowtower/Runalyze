/*global Runalyze, d3, $*/
import { createD3Plot } from '../../modules/charts/d3-plot.mjs';
import { prepareRaceResults, bestRacePerDistance, prepareAgeStandards, filterRaceResults, closestRaceDistance } from '../../modules/charts/race-performance-data.mjs';

export function renderRacePerformance(root, raceData, options) {
    const $root = $(root);
    const $plot = $root.find('[data-runalyze-race-plot]');
    const gui = {
        showOnlyPb: $root.find('[data-runalyze-race-pb]'),
        showAgeStandard: $root.find('[data-runalyze-race-standard]'),
        year: $root.find('[data-runalyze-race-year]')
    };
    const showMessage = (message, className = 'text') => {
        $plot.append($('<p>').addClass(className).text(message));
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
        plot.margin({left: 70});
        plot.size(800, 400);
        plot.xValue = function(d) { return d.distance; };
        plot.yValue = function(d) { return d.pace; };
        plot.xScale = d3.scaleLog().base(10).range([0, plot.width()]);
        plot.yScale = d3.scaleLinear().range([plot.height(), 0]);
        plot.select($plot[0]);
        plot.xAxis.tickFormat(distanceToString);
        plot.yAxisLabelsGroup = plot.svg().append("g").attr("class", "y-axis-labels y-axis-agegrade").attr("transform", "translate(-55,0)");
        plot.yAxisLabels = plot.yAxisLabelsGroup.append("text").attr("y", 0).attr("x", -plot.height() / 2).attr("transform", "rotate(270)");
        plot.yAxisLabels.append("tspan").text("Age grade").attr("class", "y-axis-label-agegrade");
        plot.yAxisLabels.append("tspan").attr("class", "separator").text("//").attr("dx", "8");
        plot.yAxisLabels.append("tspan").text("VO2max").attr("class", "y-axis-label-vo2max").attr("dx", "10");
        plot.yAxisLabels.append("tspan").attr("class", "separator").text("//").attr("dx", "8");
        plot.yAxisLabels.append("tspan").text("Pace").attr("class", "y-axis-label-pace").attr("dx", "10");
        plot.yAxisLabelsBox = plot.yAxisLabelsGroup.append("rect").attr("transform", "rotate(270)");

        var bbox = plot.yAxisLabels.node().getBBox();
        plot.yAxisLabelsBox.attr('x', bbox.x).attr('y', bbox.y).attr('width', bbox.width).attr('height', bbox.height);

        var drawCircles = function(d, c) {
            plot.drawCircles(d, c)
                .on('mouseover', function(d) { currentHoverRace = d; })
                .on('click', function(d) {
                    currentRaceFixed = false;
                    currentHoverRace = d;
                    plot.svg().selectAll('circle.clicked').classed('clicked', false);
                    showCrossbar.call(plot.plotArea().node());
                    d3.select(this).classed('clicked', true);
                    currentRaceFixed = true;
                    d3.event.stopPropagation();
                })
                .on('mouseout', function(d) { currentHoverRace = false; })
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
            $plot.find(".no-data-message").remove();

            d = filterRaceResults(allRaces, yunit, gui.showOnlyPb.is(':checked'), wr, ageStandards);
            visibleRaces = d;
            currentHoverRace = false;
            currentRaceFixed = false;
            plot.tooltip = null;
            if (isVo2max) {
                ageStandardData = ageStandardData.filter(race => Number.isFinite(race.vo2maxByTime));
            }

            if (d.length === 0) {
                showMessage(options.noDataMessage, 'text c no-data-message');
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
                    var makeAnnotations = d3.annotation()
                        .type(d3.annotationXYThreshold)
                        .accessors({
                            x: plot.xMap,
                            y: plot.yMap
                        })
                        .annotations([
                            {
                                connector: {lineType: "vertical", end: "dot"},
                                data: bestResult,
                                note: {
                                    label: distanceToString(bestResult.distance) + ": " + secondsToString(bestResult.duration),
                                    title: "Best result: " + (isAgeGrade ? (100 * bestValue).toFixed(1) + "%" : bestValue.toFixed(1))
                                },
                                dy: plot.yMap(bestResult) < 65 ? 30 : -30,
                                dx: plot.xMap(bestResult) < plot.xScale.range()[1] / 2 ? 0.1 : -0.1,
                                subject: {
                                    x1: plot.xScale(0.9 * d3.min(d, plot.xValue)),
                                    x2: plot.xScale(1.1 * d3.max(d, plot.xValue))
                                },
                                color: "#328593"
                            }
                        ]);

                    plot.plotArea().append("g").attr("class", "annotation-group").call(makeAnnotations);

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
            plot.tooltip.infoDate.append("tspan").attr("class", "label").text("Date: ");
            plot.tooltip.infoDateValue = plot.tooltip.infoDate.append("tspan").attr("class", "value");
            plot.tooltip.infoResult = plot.tooltip.box.append("text").attr("class", "crossbar-info-result").attr("x", 10).attr("y", 68);
            plot.tooltip.infoResult.append("tspan").attr("class", "label").text("Result: ");
            plot.tooltip.infoResultValue = plot.tooltip.infoResult.append("tspan").attr("class", "value");
            plot.tooltip.infoAG = plot.tooltip.box.append("text").attr("class", "crossbar-info-result").attr("x", 10).attr("y", 84);
            plot.tooltip.infoAG.append("tspan").attr("class", "label").text("Age grade: ");
            plot.tooltip.infoAGValue = plot.tooltip.infoAG.append("tspan").attr("class", "value");
            plot.tooltip.infoVO2max = plot.tooltip.box.append("text").attr("class", "crossbar-info-result").attr("x", 10).attr("y", 100);
            plot.tooltip.infoVO2max.append("tspan").attr("class", "label").text("VO2max: ");
            plot.tooltip.infoVO2maxValue = plot.tooltip.infoVO2max.append("tspan").attr("class", "value");
        };

        var getCurrentYUnit = function() {
            return currentYUnitCounter % 3 == 0 ? "agegrade" : (currentYUnitCounter % 3 == 1 ? "vo2max" : "pace");
        };

        var currentYUnitCounter = 0;
        var currentYUnit = "agegrade";
        var redraw = function() {
            currentYUnit = getCurrentYUnit();

            plot.yAxisLabelsGroup.classed("y-axis-agegrade", currentYUnit == "agegrade");
            plot.yAxisLabelsGroup.classed("y-axis-pace", currentYUnit == "pace");
            plot.yAxisLabelsGroup.classed("y-axis-vo2max", currentYUnit == "vo2max");

            drawPlot(gui.showAgeStandard.is(':checked'), currentYUnit);

            updateYearSelection();
        };
        var updateYearSelection = function() {
            var y = gui.year.val();

            if (y == "all") {
                $plot.removeClass("with-year-selection");
                $plot.find(".current-year").removeClass("current-year");
            } else {
                $plot.addClass("with-year-selection");
                $plot.find("circle:not(.year-"+ y +")").removeClass("current-year");
                $plot.find("circle.year-"+ y).addClass("current-year");
            }
        };

        redraw();

        var showCrossbar = function() {
            if (currentRaceFixed || !plot.tooltip) {
                return;
            }

            var pos = d3.mouse(this);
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

        plot.yAxisLabelsBox.on('click', function() {
            ++currentYUnitCounter;
            redraw();
        });

        gui.showOnlyPb.click(redraw);
        gui.showAgeStandard.click(redraw);
        gui.year.on('change', updateYearSelection);
    } catch (error) {
        console.error(error);
        $plot.empty();
        showMessage(options.errorMessage);
    } finally {
        $plot.removeClass('loading');
    }
}
