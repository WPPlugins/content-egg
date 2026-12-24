/*
 * Content Egg > Price History: the chart of one product's stored points.
 * Counted points make a stepped line; points the plugin or the owner hid are
 * rings, sold-out points are squares. Data: canvas[data-ph-admin].
 */
(function () {
    'use strict';

    var VIS_AUTO = 1;
    var VIS_OWNER_HIDDEN = 2;

    function parse(d) {
        var m = /^(\d+)-(\d+)-(\d+)[ T](\d+):(\d+):(\d+)/.exec(d);
        return m ? new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +m[6]).getTime() : Date.parse(d);
    }

    function init(canvas) {
        if (typeof Chart === 'undefined') {
            return;
        }
        var data = JSON.parse(canvas.getAttribute('data-ph-admin'));
        var t = data.texts;
        var money;
        try {
            money = new Intl.NumberFormat(undefined, { style: 'currency', currency: data.currency || 'USD' });
        } catch (e) {
            money = { format: function (v) { return v.toFixed(2); } };
        }

        var line = [];
        var hidden = [];
        var out = [];
        var last = null;
        data.points.forEach(function (p) {
            var x = parse(p.d);
            if (p.v === VIS_AUTO || p.v === VIS_OWNER_HIDDEN) {
                hidden.push({ x: x, y: p.p, v: p.v });
            } else if (p.oos) {
                out.push({ x: x, y: p.p });
                line.push({ x: x, y: null });
                last = null;
            } else {
                line.push({ x: x, y: p.p });
                last = p.p;
            }
        });
        if (last !== null) {
            line.push({ x: parse(data.now), y: last });
        }

        // The scale follows the points that count. A glitch far outside them
        // (the $1 spike) is drawn at the edge of the chart and keeps its real
        // price in the tooltip, so it does not flatten everything else.
        var counted = line.filter(function (p) { return p.y !== null; }).map(function (p) { return p.y; });
        var lo = counted.length ? Math.min.apply(null, counted) : 0;
        var hi = counted.length ? Math.max.apply(null, counted) : 1;
        var pad = (hi - lo) * 0.15 || hi * 0.05 || 1;
        var yMin = Math.max(0, lo - pad);
        var yMax = hi + pad;
        hidden.forEach(function (p) {
            p.real = p.y;
            p.y = Math.min(yMax, Math.max(yMin, p.y));
        });
        out.forEach(function (p) {
            p.real = p.y;
            p.y = Math.min(yMax, Math.max(yMin, p.y));
        });

        new Chart(canvas, {
            type: 'line',
            data: {
                datasets: [
                    { label: t.shown, data: line, stepped: 'after', borderColor: '#2271b1', backgroundColor: 'rgba(34,113,177,.12)', fill: true, borderWidth: 2, pointRadius: 3, pointBackgroundColor: '#2271b1', spanGaps: false },
                    { label: t.auto, data: hidden, showLine: false, pointStyle: 'circle', pointRadius: 6, borderWidth: 2, backgroundColor: 'rgba(255,255,255,0)', pointBorderColor: function (c) { return c.raw && c.raw.v === VIS_AUTO ? '#d63638' : '#787c82'; } },
                    { label: t.oos, data: out, showLine: false, pointStyle: 'rect', pointRadius: 5, borderWidth: 2, backgroundColor: '#787c82', pointBorderColor: '#787c82' }
                ]
            },
            options: {
                interaction: { mode: 'nearest', intersect: true },
                scales: {
                    x: { type: 'time', ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 10 } },
                    y: { beginAtZero: false, suggestedMin: yMin, suggestedMax: yMax, ticks: { callback: function (v) { return money.format(v); } } }
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            title: function (items) { return new Date(items[0].parsed.x).toLocaleString(); },
                            label: function (item) {
                                var label = item.dataset.label;
                                if (item.datasetIndex === 1) {
                                    label = item.raw.v === VIS_AUTO ? t.auto : t.owner;
                                }
                                var real = item.raw && item.raw.real !== undefined ? item.raw.real : item.parsed.y;
                                return label + ': ' + money.format(real);
                            }
                        }
                    }
                }
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('canvas[data-ph-admin]').forEach(init);
    });
})();
