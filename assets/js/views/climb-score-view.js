import { radialProgress } from '../../modules/feature-widgets.mjs';
import { secondsToString } from '../../modules/common.mjs';
import { prepareClimbProfile, climbDuration, climbProfileSegments } from '../../modules/charts/climb-profile.mjs';

window.Runalyze.ClimbScoreView = function (stream, unitSystem, errorMessage) {
    var $plot = $("#hill-score-elevation-plot");
    const showError = element => {
        element.empty().append($('<p class="text">').append($('<em>').text(errorMessage))).removeClass('loading');
    };
    let profile;
    try {
        profile = prepareClimbProfile(stream, unitSystem.transformer.distance, unitSystem.transformer.elevation);
    } catch (error) {
        console.error(error);
        showError($plot);
        return;
    }
    const { raw: untransformedData, display: data, times } = profile;
    var score = ClimbScore(untransformedData);
    var hillScore = score.totalScore.weightedSumClimbs;

    var $circleScore = $("#hill-score-progress");

    radialProgress($circleScore, hillScore / 10.0, hillScore);

    var $flatOrHilly = $("#hill-score-hilly-or-not");
    var $flatOrHillyScore = $flatOrHilly.find(".hilly-score-hilly-or-not-score");
    var $flatOrHillyBar = $flatOrHilly.find(".hilly-score-hilly-or-not-bar");

    $($flatOrHillyScore[0]).text(score.percentageHilly.toFixed(0) + "%");
    $($flatOrHillyScore[1]).text(score.percentageFlat.toFixed(0) + "%");
    $($flatOrHillyBar[0]).css('width', (0.99 * score.percentageHilly).toFixed(0) + "%");
    $($flatOrHillyBar[1]).css('width', (0.99 * score.percentageFlat).toFixed(0) + "%");

    var $table = $("#climb-table");

    if (score.climbs.length) {
        $table.find("tr").remove();

        var margin = {top: 10, right: 10, bottom: 30, left: 50},
            height = 200,
            width = 690 - margin.left - margin.right;

        $.each(score.climbs, function (i, climb) {
            climb.duration = climbDuration(times, climb);

            $('<tr class="climb-details">' +
                '<td>' + unitSystem.formatter.distance(unitSystem.transformer.distance(climb.distanceStart)) + '</td>' +
                '<td>' + unitSystem.formatter.elevation(unitSystem.transformer.elevation(climb.elevation / 1000)) + '</td>' +
                '<td>' + unitSystem.formatter.distance(unitSystem.transformer.distance(climb.distance)) + '</td>' +
                '<td>' + climb.gradient.toFixed(1) + ' &#37;</td>' +
                '<td class="c">' + climb.category + '</td>' +
                '<td>' + climb.scoreFietsSum.toFixed(1) + '</td>' +
                '<td>' + (climb.duration === null ? '-' : secondsToString(climb.duration, true)) + '</td>' +
                '<td>' + (climb.duration === null ? '-' : unitSystem.formatter.pace(unitSystem.transformer.pace(climb.duration / climb.distance))) + '</td>' +
                '<td>' + (climb.duration === null ? '-' : unitSystem.formatter.elevation(unitSystem.transformer.elevation(climb.elevation / (climb.duration / 3600) / 1000)) + '/h') + '</td>' +
                '</tr>')
                .appendTo($table)
                .on('mouseover', function(){ $(this).addClass('highlight'); $plot.find('.climb:eq('+i+')').addClass('hover'); })
                .on('mouseout', function(){ $(this).removeClass('highlight'); $plot.find('.climb:eq('+i+')').removeClass('hover'); })
                .on('click', function(){
                    var closeEvent = $(this).find('.highlight').length;

                    $table.find('.highlight').removeClass('highlight');
                    $table.find('.climb-profile').fadeOut();
                    $plot.find('.climb.clicked').removeClass('clicked');

                    if (closeEvent) {
                        return;
                    }

                    $(this).find('td').addClass('highlight');
                    $plot.find('.climb:eq('+i+')').addClass('clicked');

                    if ($(this).next().hasClass('climb-profile')) {
                        $(this).next().fadeIn();
                    } else {
                        $('<tr class="climb-profile">' +
                            '<td colspan="9">' +
                            '<div id="hill-score-climb-profile-' + i + '" class="svg-container loading" style="min-height:200px;margin-left:auto"></div>' +
                            '</td></tr>').insertAfter($(this));

                        try {
                            const climbData = data.slice(climb.indexStart, climb.indexEnd + 1)
                                .map(point => [point[0] - data[climb.indexStart][0], point[1]]);
                            const segments = climbProfileSegments(
                                untransformedData.slice(climb.indexStart, climb.indexEnd + 1), climbData);

                            var climbPlot = d3.runalyzeplot(climbData).size(690, 200);
                            climbPlot.yValue = function(d) { return d[1]; };

                            var yDomainClimb = [d3.min(climbData, climbPlot.yValue), d3.max(climbData, climbPlot.yValue)],
                                h = climbPlot.height();

                            climbPlot.yScale = d3.scaleLinear().range([h, 0]).domain([yDomainClimb[0] - 0.1*(yDomainClimb[1]-yDomainClimb[0]), yDomainClimb[1]]).nice();
                            climbPlot.select("#hill-score-climb-profile-"+i);

                            climbPlot.xAxis.tickFormat(unitSystem.formatter.distance);
                            climbPlot.yAxis.tickFormat(unitSystem.formatter.elevation).ticks(6);

                            climbPlot.drawAxes();
                            climbPlot.drawYGrid(6);

                            for (const { points: segData, grade: segGrade, alpha: segAlpha, showLabel } of segments) {
                                climbPlot.plotArea().append("path")
                                    .datum(segData)
                                    .attr("class", "area")
                                    .attr("stroke-width", "0")
                                    .attr("fill", d3.interpolateOrRd(segAlpha))
                                    .attr("d", d3.area().x(climbPlot.xMap).y0(h).y1(climbPlot.yMap));

                                climbPlot.plotArea().append("path")
                                    .attr("fill", "none")
                                    .attr("stroke", "#999")
                                    .attr("stroke-width", "2px")
                                    .attr("d", d3.line().x(climbPlot.xMap).y(climbPlot.yMap)(segData));

                                if (showLabel) {
                                    climbPlot.plotArea().append("text")
                                        .attr("class", "c")
                                        .attr("x", climbPlot.xMap([(segData[segData.length-1][0] + segData[0][0])/2, 0]))
                                        .attr("y", h-5)
                                        .text(segGrade.toFixed(1)+'%');
                                }
                            }
                        } catch (e) {
                            console.log(e);

                            showError($('#hill-score-climb-profile-'+i));
                        } finally {
                            $('#hill-score-climb-profile-'+i).removeClass('loading');
                        }
                    }
                });
        });
    }

    try {
        var plot = d3.runalyzeplot(data).size(690, 200);
        plot.yValue = function(d) { return d[1]; };

        var yDomain = [d3.min(data, plot.yValue), d3.max(data, plot.yValue)];

        plot.yScale = d3.scaleLinear().range([plot.height(), 0]).domain([Math.max(Math.min(0, yDomain[0]), yDomain[0]-.2*(yDomain[1]-yDomain[0])), yDomain[1]+.2*(yDomain[1]-yDomain[0])]).nice();
        plot.select("#hill-score-elevation-plot");

        plot.xAxis.tickFormat(unitSystem.formatter.distance);
        plot.yAxis.tickFormat(unitSystem.formatter.elevation).ticks(6);

        plot.drawAxes();
        plot.drawYGrid(6);
        plot.drawArea(data, "elevation");

        var climbArea = plot.svg().append("g");

        $.each(score.climbs, function (i, c) {
            var g = climbArea.append("g").attr("class", "climb"),
                x0 = plot.xMap(data[c.indexStart]),
                y0 = plot.yMap(data[c.indexStart]),
                x = plot.xMap(data[c.indexEnd]),
                y = plot.yMap(data[c.indexEnd]),
                h = plot.height(),
                b = g.append("g").attr("class", "climb-badge")
                    .attr("transform", "translate(" + x + "," + (y - 10) + ")");

            b.append("circle").attr("r", "7");
            b.append("text").text(c.category);

            g.append("path").attr("class", "climb-profile")
                .datum(data.slice(c.indexStart, c.indexEnd + 1))
                .attr("d", d3.area().x(plot.xMap).y0(h).y1(plot.yMap));

            g.append("line").attr("class", "climb-start").attr("x1", x0).attr("x2", x0).attr("y1", h).attr("y2", y0);
            g.append("line").attr("class", "climb-end").attr("x1", x).attr("x2", x).attr("y1", h).attr("y2", y);

            g.on('mouseover', function (){ $table.find('tr.climb-details:eq('+ i +')').addClass('highlight') });
            g.on('mouseout', function (){ $table.find('tr.climb-details:eq('+ i +')').removeClass('highlight') });
        });
    } catch (e) {
        console.log(e);

        showError($plot);
    } finally {
        $plot.removeClass('loading');
    }
};
