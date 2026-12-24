/* PosInnova dashboards: draws the widgets App\Analytics\Dashboards\* send (ECharts 5, Apache-2.0), the "see the figures"
 * tables, pictures, printing, and the presentation / TV mode. Config: window.PI_DASH {data, query, tv, L, locale}. */
(function () {
    'use strict';
    var C = window.PI_DASH || {};
    var L = C.L || {};
    var charts = [];      // [{el, chart}] on the page
    var showCharts = [];  // in the presentation
    var widgets = [];
    var period = null;
    var PALETTE = ['#0f766e', '#2563eb', '#c2410c', '#7c3aed', '#0891b2', '#ca8a04', '#be185d', '#4d7c0f', '#64748b', '#9333ea'];

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }
    function tr(key, rep) {
        var s = L[key] || key;
        Object.keys(rep || {}).forEach(function (k) { s = s.replace(':' + k, rep[k]); });
        return s;
    }
    function money(v) {
        return typeof __currency_trans_from_en === 'function' ? __currency_trans_from_en(v, true) : Number(v).toLocaleString();
    }
    function num(v, dec) {
        return typeof __number_f === 'function' ? __number_f(v, false, false, dec || 0) : Number(v).toLocaleString();
    }
    function fmt(v, f) {
        if (v == null || isNaN(v)) return '—';
        if (f === 'money') return money(v);
        if (f === 'pct') return num(v, 1) + ' %';
        if (f === 'days') return num(v, 1) + ' ' + (L.days_unit || 'd');
        if (f === 'minutes') return num(v, 0) + ' min';
        return num(v, 0);
    }
    /** short figures on the axes: 1.2k, 3.4M */
    function short(v) {
        var a = Math.abs(v);
        if (a >= 1e9) return (v / 1e9).toFixed(a >= 1e10 ? 0 : 1).replace(/\.0$/, '') + 'B';
        if (a >= 1e6) return (v / 1e6).toFixed(a >= 1e7 ? 0 : 1).replace(/\.0$/, '') + 'M';
        if (a >= 1e3) return (v / 1e3).toFixed(a >= 1e4 ? 0 : 1).replace(/\.0$/, '') + 'k';
        return String(Math.round(v * 100) / 100);
    }

    /* ---------- options per widget type ---------- */
    function base(dark) {
        var ink = dark ? '#cbd5e1' : '#475467', grid = dark ? 'rgba(255,255,255,.08)' : '#eef0f3';
        return {
            ink: ink, gridLine: grid,
            o: {
                color: PALETTE,
                textStyle: {fontFamily: 'inherit', color: ink},
                animationDuration: 600,
                tooltip: {confine: true, backgroundColor: dark ? '#111827' : '#fff', borderColor: dark ? '#334155' : '#e4e7ec', textStyle: {color: dark ? '#e5e7eb' : '#101828', fontSize: 12.5}},
            },
        };
    }
    function axisTip(f) {
        return function (ps) {
            if (!ps.length) return '';
            var h = '<b>' + esc(ps[0].axisValueLabel || ps[0].name) + '</b>';
            ps.forEach(function (p) {
                if (p.seriesType === 'custom') return;
                h += '<br>' + p.marker + esc(p.seriesName) + ': <b>' + fmt(Array.isArray(p.value) ? p.value[1] : p.value, f) + '</b>';
            });
            return h;
        };
    }
    var OPT = {
        combo: function (w, d) {
            var b = base(d), o = b.o;
            o.legend = {top: 0, textStyle: {color: b.ink}, itemWidth: 14, itemHeight: 9};
            o.grid = {left: 8, right: 12, top: 34, bottom: 6, containLabel: true};
            o.tooltip.trigger = 'axis';
            o.tooltip.formatter = axisTip(w.format);
            o.xAxis = {type: 'category', data: w.x, axisTick: {show: false}, axisLine: {lineStyle: {color: b.gridLine}}, axisLabel: {color: b.ink, hideOverlap: true}};
            o.yAxis = {type: 'value', splitLine: {lineStyle: {color: b.gridLine}}, axisLabel: {color: b.ink, formatter: short}};
            o.series = w.series.map(function (s) {
                var r = {name: s.name, type: s.type, data: s.data, itemStyle: {color: s.color}, emphasis: {focus: 'series'}};
                if (s.stack) r.stack = s.stack;
                if (s.type === 'bar') { r.barMaxWidth = 26; r.itemStyle.borderRadius = s.stack ? 0 : [4, 4, 0, 0]; }
                if (s.type === 'line') { r.smooth = true; r.symbolSize = 5; r.lineStyle = {width: 2.5, type: s.dashed ? 'dashed' : 'solid', color: s.color}; }
                return r;
            });
            if (w.x.length > 40) o.dataZoom = [{type: 'inside'}];
            return o;
        },
        bars: function (w, d) {
            var b = base(d), o = b.o;
            // a label of three words takes three lines in a narrow card: room for the last one
            var tall = Math.max(40, ((w._cw || 600) - 70) / w.x.length - 6) < 70 && w.x.some(function (x) { return String(x).split(' ').length > 2; });
            o.grid = {left: 8, right: 12, top: 14, bottom: tall ? 20 : 6, containLabel: true};
            o.tooltip.trigger = 'axis';
            o.tooltip.axisPointer = {type: 'shadow'};
            o.tooltip.formatter = axisTip(w.format);
            o.xAxis = {type: 'category', data: w.x, axisTick: {show: false}, axisLine: {lineStyle: {color: b.gridLine}}, axisLabel: {color: b.ink, interval: 0, fontSize: w.x.length > 3 ? 10.5 : 12, width: Math.max(40, ((w._cw || 600) - 70) / w.x.length - 6), overflow: 'break', lineHeight: 13}};
            o.yAxis = {type: 'value', splitLine: {lineStyle: {color: b.gridLine}}, axisLabel: {color: b.ink, formatter: short}};
            if (w.series.length > 1) o.legend = {top: 0, textStyle: {color: b.ink}};
            o.series = w.series.map(function (s) {
                return {name: s.name, type: 'bar', barMaxWidth: 48, stack: w.stacked ? 'a' : undefined,
                    data: s.data.map(function (v, i) { return s.colors ? {value: v, itemStyle: {color: s.colors[i % s.colors.length]}} : v; }),
                    itemStyle: {color: s.color, borderRadius: w.stacked ? 0 : [5, 5, 0, 0]},
                    label: {show: !w.stacked && w.x.length <= 8, position: 'top', color: b.ink, fontSize: 11, formatter: function (p) { return short(p.value); }}};
            });
            return o;
        },
        hbars: function (w, d) {
            var b = base(d), o = b.o, items = w.items.slice();
            o.grid = {left: 6, right: 56, top: 6, bottom: 4, containLabel: true};
            o.tooltip.trigger = 'item';
            o.tooltip.formatter = function (p) {
                var it = items[p.dataIndex];
                return '<b>' + esc(it.name) + '</b><br>' + fmt(it.value, w.format) + (it.note ? '<br><span style="opacity:.75">' + esc(it.note) + '</span>' : '');
            };
            o.xAxis = {type: 'value', show: false};
            o.yAxis = {type: 'category', inverse: true, data: items.map(function (i) { return i.name; }), axisTick: {show: false}, axisLine: {show: false},
                axisLabel: {color: b.ink, width: d ? 260 : 150, overflow: 'truncate'}};
            var max = Math.max.apply(null, items.map(function (i) { return i.value; }).concat([0]));
            o.series = [{type: 'bar', barMaxWidth: 20, data: items.map(function (it, i) {
                return {value: it.value, itemStyle: {color: it.color || (i === 0 ? '#0f766e' : '#14b8a6'), borderRadius: [0, 5, 5, 0]}};
            }), showBackground: true, backgroundStyle: {color: d ? 'rgba(255,255,255,.04)' : '#f5f7f9', borderRadius: [0, 5, 5, 0]},
                label: {show: true, position: 'right', color: b.ink, fontSize: 11.5, formatter: function (p) { return short(p.value); }}}];
            o.xAxis.max = max * 1.02 || 1;
            return o;
        },
        donut: function (w, d) {
            var b = base(d), o = b.o, total = w.items.reduce(function (a, i) { return a + i.value; }, 0);
            o.tooltip.trigger = 'item';
            o.tooltip.formatter = function (p) { return p.marker + '<b>' + esc(p.name) + '</b><br>' + fmt(p.value, w.format) + ' · ' + p.percent + ' %'; };
            var nar = !!w._narrow, cx = nar ? '50%' : '35%', cy = nar ? '38%' : '52%';
            o.legend = nar ? {type: 'scroll', orient: 'horizontal', left: 'center', bottom: 0, textStyle: {color: b.ink, width: 120, overflow: 'truncate'}, itemWidth: 10, itemHeight: 10}
                : {type: 'scroll', orient: 'vertical', right: 0, top: 'middle', textStyle: {color: b.ink, width: d ? 300 : 150, overflow: 'truncate'}, itemWidth: 10, itemHeight: 10};
            o.title = {text: short(total), subtext: w.total_label || '', left: cx, top: nar ? '31%' : '45%', textAlign: 'center',
                textStyle: {fontSize: d ? 30 : 17, fontWeight: 800, color: d ? '#fff' : '#101828'}, subtextStyle: {color: b.ink}};
            o.series = [{type: 'pie', radius: nar ? ['40%', '62%'] : ['48%', '74%'], center: [cx, cy], avoidLabelOverlap: true, label: {show: false},
                itemStyle: {borderColor: d ? '#0b1220' : '#fff', borderWidth: 2, borderRadius: 4},
                data: w.items.map(function (i) { return {name: i.name, value: i.value, itemStyle: i.color ? {color: i.color} : undefined}; })}];
            return o;
        },
        /** two-sided bars: men to the left, women to the right, by age group */
        pyramid: function (w, d) {
            var b = base(d), o = b.o, a = w.series[0], z = w.series[1];
            var max = Math.max.apply(null, a.data.concat(z.data).concat([1]));
            o.legend = {top: 0, textStyle: {color: b.ink}, itemWidth: 12, itemHeight: 9};
            o.grid = {left: 6, right: 30, top: 30, bottom: 4, containLabel: true};
            o.tooltip.trigger = 'axis';
            o.tooltip.axisPointer = {type: 'shadow'};
            o.tooltip.formatter = function (ps) {
                return '<b>' + esc(ps[0].name) + '</b>' + ps.map(function (p) { return '<br>' + p.marker + esc(p.seriesName) + ': <b>' + fmt(Math.abs(p.value), w.format) + '</b>'; }).join('');
            };
            o.xAxis = {type: 'value', min: -max, max: max, splitLine: {lineStyle: {color: b.gridLine}}, axisLabel: {color: b.ink, formatter: function (v) { return short(Math.abs(v)); }}};
            o.yAxis = {type: 'category', data: w.y, axisTick: {show: false}, axisLine: {show: false}, axisLabel: {color: b.ink}};
            o.series = [
                {name: a.name, type: 'bar', stack: 'p', data: a.data.map(function (v) { return -v; }), itemStyle: {color: a.color, borderRadius: [4, 0, 0, 4]}, barMaxWidth: 22,
                    label: {show: true, position: 'left', color: b.ink, fontSize: 10.5, formatter: function (p) { return p.value ? Math.abs(p.value) : ''; }}},
                {name: z.name, type: 'bar', stack: 'p', data: z.data, itemStyle: {color: z.color, borderRadius: [0, 4, 4, 0]}, barMaxWidth: 22,
                    label: {show: true, position: 'right', color: b.ink, fontSize: 10.5, formatter: function (p) { return p.value || ''; }}},
            ];
            return o;
        },
        waterfall: function (w, d) {
            var b = base(d), o = b.o, run = 0, bars = [];
            w.steps.forEach(function (s) {
                var lo, hi;
                if (s.kind === 'total') { lo = Math.min(0, s.value); hi = Math.max(0, s.value); run = s.value; } else { lo = Math.min(run, run + s.value); hi = Math.max(run, run + s.value); run += s.value; }
                bars.push({lo: lo, hi: hi, v: s.value, kind: s.kind, label: s.label});
            });
            o.grid = {left: 8, right: 10, top: 16, bottom: 6, containLabel: true};
            o.tooltip.trigger = 'item';
            o.tooltip.formatter = function (p) { var x = bars[p.dataIndex]; return '<b>' + esc(x.label) + '</b><br>' + fmt(x.v, w.format); };
            o.xAxis = {type: 'category', data: bars.map(function (x) { return x.label; }), axisTick: {show: false}, axisLine: {lineStyle: {color: b.gridLine}},
                axisLabel: {color: b.ink, interval: 0, fontSize: 10.5, width: 64, overflow: 'break'}};
            var lo = Math.min.apply(null, bars.map(function (x) { return x.lo; }));
            if ((w._cw || 600) < bars.length * 74) { // a narrow card: the steps one under the other, each with its name and amount
                o.grid = {left: 8, right: 58, top: 6, bottom: 6, containLabel: true};
                o.yAxis = {type: 'category', inverse: true, data: bars.map(function (x) { return x.label; }), axisTick: {show: false}, axisLine: {lineStyle: {color: b.gridLine}},
                    axisLabel: {color: b.ink, interval: 0, fontSize: 11, width: 86, overflow: 'break'}};
                o.xAxis = {type: 'value', min: lo < 0 ? undefined : 0, splitLine: {lineStyle: {color: b.gridLine}}, axisLabel: {show: false}};
                o.series = [{type: 'custom', data: bars.map(function (x, i) { return [x.lo, x.hi, i]; }), encode: {x: [0, 1], y: 2},
                    renderItem: function (params, api) {
                        var i = api.value(2), a = api.coord([api.value(0), i]), z = api.coord([api.value(1), i]), ht = api.size([0, 1])[1] * 0.56, x = bars[i];
                        var col = x.kind === 'total' ? (x.v < 0 ? '#b42318' : '#0f766e') : (x.v < 0 ? '#f97066' : '#32d583');
                        return {type: 'group', children: [
                            {type: 'rect', shape: {x: a[0], y: a[1] - ht / 2, width: Math.max(2, z[0] - a[0]), height: ht, r: 3}, style: {fill: col}},
                            {type: 'text', style: {text: short(x.v), x: z[0] + 5, y: a[1], textAlign: 'left', textVerticalAlign: 'middle', fill: b.ink, fontSize: 11, fontWeight: 700}},
                        ]};
                    }}];
                return o;
            }
            o.yAxis = {type: 'value', min: lo < 0 ? undefined : 0, splitLine: {lineStyle: {color: b.gridLine}}, axisLabel: {color: b.ink, formatter: short}};
            o.series = [{type: 'custom', data: bars.map(function (x, i) { return [i, x.lo, x.hi]; }), encode: {x: 0, y: [1, 2]},
                renderItem: function (params, api) {
                    var i = api.value(0), a = api.coord([i, api.value(1)]), z = api.coord([i, api.value(2)]), wd = api.size([1, 0])[0] * 0.56, x = bars[i];
                    var col = x.kind === 'total' ? (x.v < 0 ? '#b42318' : '#0f766e') : (x.v < 0 ? '#f97066' : '#32d583');
                    return {type: 'group', children: [
                        {type: 'rect', shape: {x: a[0] - wd / 2, y: z[1], width: wd, height: Math.max(1, a[1] - z[1]), r: 3}, style: {fill: col}},
                        {type: 'text', style: {text: short(x.v), x: a[0], y: z[1] - 4, textAlign: 'center', textVerticalAlign: 'bottom', fill: b.ink, fontSize: d ? 14 : 10.5, fontWeight: 700}},
                    ]};
                }}];
            return o;
        },
        heatmap: function (w, d) {
            var b = base(d), o = b.o, max = 0;
            var data = (w.data || []).map(function (r) { max = Math.max(max, r[2]); return [r[0], r[1], r[2], r[3]]; });
            o.grid = {left: 6, right: 8, top: 6, bottom: 34, containLabel: true};
            o.tooltip.trigger = 'item';
            o.tooltip.formatter = function (p) {
                return '<b>' + esc(w.y[p.value[1]]) + ' ' + esc(w.x[p.value[0]]) + 'h</b><br>' + fmt(p.value[2], 'int') + (p.value[3] != null ? ' · ' + money(p.value[3]) : '');
            };
            o.xAxis = {type: 'category', data: w.x, splitArea: {show: false}, axisTick: {show: false}, axisLine: {show: false}, axisLabel: {color: b.ink, fontSize: 10, interval: 1}};
            o.yAxis = {type: 'category', data: w.y, inverse: true, axisTick: {show: false}, axisLine: {show: false}, axisLabel: {color: b.ink}};
            o.visualMap = {min: 0, max: max || 1, calculable: false, orient: 'horizontal', left: 'center', bottom: 0, itemHeight: 120, itemWidth: 10,
                textStyle: {color: b.ink, fontSize: 10}, inRange: {color: d ? ['#13202f', '#115e59', '#2dd4bf'] : ['#f0fdfa', '#5eead4', '#0f766e']}};
            o.series = [{type: 'heatmap', data: data, itemStyle: {borderColor: d ? '#0b1220' : '#fff', borderWidth: 1, borderRadius: 2}, emphasis: {itemStyle: {borderColor: '#111', borderWidth: 1}}}];
            return o;
        },
        funnel: function (w, d) {
            var b = base(d), o = b.o, first = (w.items[0] || {}).value || 0;
            o.tooltip.trigger = 'item';
            o.tooltip.formatter = function (p) { return '<b>' + esc(p.name) + '</b><br>' + fmt(p.value, w.format) + (first ? ' · ' + Math.round(p.value / first * 100) + ' %' : ''); };
            o.series = [{type: 'funnel', left: '6%', width: '88%', top: 8, bottom: 8, sort: 'none', gap: 3, minSize: '12%',
                label: {position: 'inside', color: '#fff', fontWeight: 700, formatter: function (p) { return p.name + '  ' + short(p.value); }},
                data: w.items.map(function (i) { return {name: i.name, value: i.value}; })}];
            return o;
        },
        sankey: function (w, d) {
            var b = base(d), o = b.o;
            o.tooltip.trigger = 'item';
            o.tooltip.formatter = function (p) {
                return p.dataType === 'edge' ? esc(p.data.source) + ' → ' + esc(p.data.target) + '<br><b>' + fmt(p.data.value, w.format) + '</b>' : '<b>' + esc(p.name) + '</b><br>' + fmt(p.value, w.format);
            };
            o.series = [{type: 'sankey', left: 8, right: d ? 230 : 170, top: 10, bottom: 10, nodeGap: 12, emphasis: {focus: 'adjacency'}, draggable: false, layoutIterations: 64,
                data: w.nodes.map(function (n, i) { return {name: n.name, itemStyle: {color: n.color || PALETTE[i % PALETTE.length]}}; }), links: w.links,
                lineStyle: {color: 'gradient', opacity: d ? 0.35 : 0.28, curveness: 0.5},
                label: {color: d ? '#e5e7eb' : '#101828', fontSize: d ? 15 : 12, fontWeight: 600, formatter: function (p) { return p.name + '  ' + short(p.value); }}}];
            return o;
        },
        gauge: function (w, d) {
            var b = base(d), o = b.o, max = w.max || 100;
            o.series = [{type: 'gauge', min: 0, max: max, startAngle: 210, endAngle: -30, radius: '92%', center: ['50%', '58%'],
                progress: {show: true, width: 14, itemStyle: {color: w.color || '#0f766e'}}, axisLine: {lineStyle: {width: 14, color: [[1, d ? 'rgba(255,255,255,.08)' : '#eef0f3']]}},
                axisTick: {show: false}, splitLine: {show: false}, axisLabel: {show: false}, pointer: {show: false}, anchor: {show: false},
                title: {offsetCenter: [0, '34%'], color: b.ink, fontSize: d ? 16 : 12}, detail: {offsetCenter: [0, '0%'], fontSize: d ? 40 : 26, fontWeight: 800, color: d ? '#fff' : '#101828',
                    formatter: function (v) { return fmt(v, w.format); }},
                data: [{value: w.value, name: w.label || ''}]}];
            return o;
        },
    };

    /* ---------- the figures behind a chart, as a table ---------- */
    function rows(w) {
        var h = [], r = [];
        if (w.type === 'combo' || w.type === 'bars') {
            h = [''].concat(w.series.map(function (s) { return s.name; }));
            w.x.forEach(function (x, i) { r.push([x].concat(w.series.map(function (s) { return fmt(s.data[i], w.format); }))); });
        } else if (w.type === 'hbars' || w.type === 'donut' || w.type === 'funnel') {
            var tot = w.items.reduce(function (a, i) { return a + i.value; }, 0);
            h = ['', '', '%'];
            w.items.forEach(function (i) { r.push([i.name + (i.note ? ' — ' + i.note : ''), fmt(i.value, w.format), tot ? num(i.value / tot * 100, 1) : '']); });
        } else if (w.type === 'waterfall') {
            h = ['', ''];
            w.steps.forEach(function (s) { r.push([s.kind === 'total' ? '<b>' + esc(s.label) + '</b>' : esc(s.label), fmt(s.value, w.format)]); });
            return {h: h, r: r, raw: true};
        } else if (w.type === 'heatmap') {
            h = [''].concat(w.x);
            var m = w.y.map(function () { return w.x.map(function () { return 0; }); });
            (w.data || []).forEach(function (c) { m[c[1]][c[0]] = c[2]; });
            w.y.forEach(function (y, i) { r.push([y].concat(m[i].map(function (v) { return v || ''; }))); });
        } else if (w.type === 'pyramid') {
            h = [''].concat(w.series.map(function (x) { return x.name; }));
            w.y.forEach(function (y, i) { r.push([y].concat(w.series.map(function (x) { return fmt(x.data[i], w.format); }))); });
        } else if (w.type === 'sankey') {
            h = ['', '', ''];
            w.links.forEach(function (l) { r.push([l.source, l.target, fmt(l.value, w.format)]); });
        }
        return {h: h, r: r};
    }
    function tableHtml(w) {
        if (w.type === 'table') {
            return '<table><thead><tr>' + w.columns.map(function (c) { return '<th class="' + (c.num ? 'n' : '') + '">' + esc(c.label) + '</th>'; }).join('') + '</tr></thead><tbody>' +
                w.rows.map(function (row) {
                    return '<tr>' + w.columns.map(function (c) {
                        var v = row[c.key], t = c.format ? fmt(v, c.format) : esc(v);
                        if (c.link && row[c.link]) t = '<a href="' + esc(row[c.link]) + '">' + t + '</a>';
                        return '<td class="' + (c.num ? 'n' : '') + '">' + t + '</td>';
                    }).join('') + '</tr>';
                }).join('') + '</tbody></table>';
        }
        var t = rows(w);
        return '<table><thead><tr>' + t.h.map(function (x, i) { return '<th class="' + (i ? 'n' : '') + '">' + esc(x) + '</th>'; }).join('') + '</tr></thead><tbody>' +
            t.r.map(function (row) { return '<tr>' + row.map(function (x, i) { return '<td class="' + (i ? 'n' : '') + '">' + (t.raw ? x : esc(x)) + '</td>'; }).join('') + '</tr>'; }).join('') + '</tbody></table>';
    }

    function isEmpty(w) {
        if (w.type === 'combo' || w.type === 'bars') return !w.series.some(function (s) { return s.data.some(function (v) { return Math.abs(v) > 0.005; }); });
        if (w.type === 'hbars' || w.type === 'donut' || w.type === 'funnel') return !w.items.length || !w.items.some(function (i) { return i.value > 0; });
        if (w.type === 'heatmap') return !(w.data || []).length;
        if (w.type === 'sankey') return !(w.links || []).length;
        if (w.type === 'pyramid') return !w.series.some(function (x) { return x.data.some(function (v) { return v > 0; }); });
        if (w.type === 'waterfall') return !w.steps.some(function (s) { return Math.abs(s.value) > 0.005; });
        return false;
    }

    /* ---------- figure cards ---------- */
    function kpiHtml(k) {
        var d = '';
        if (k.delta != null) {
            var up = k.delta > 0, cls = Math.abs(k.delta) < 0.05 ? 'flat' : ((up === (k.good !== 'down')) ? 'good' : 'bad');
            d = '<span class="pd-kd ' + cls + '">' + (Math.abs(k.delta) < 0.05 ? '=' : (up ? '▲' : '▼')) + ' ' + num(Math.abs(k.delta), 1) + ' %</span>';
        }
        var tag = k.link ? 'a href="' + esc(k.link) + '"' : 'div';
        return '<' + tag + ' class="pd-k" data-kpi="' + esc(k.key) + '"><div class="pd-kl">' + esc(k.label) + '</div>' +
            '<div class="pd-kv" title="' + esc(fmt(k.value, k.format)) + '">' + esc(fmt(k.value, k.format)) + '</div>' +
            '<div class="pd-kn">' + d + (k.then != null && period && period.compare_label ? '<span class="pd-kt">' + esc(tr('vs', {dates: fmt(k.then, k.format)})) + '</span>' : '') + '</div>' +
            (k.note ? '<div class="pd-kn">' + esc(k.note) + '</div>' : '') +
            (k.spark && k.spark.length > 1 ? '<div class="pd-ks"></div>' : '') + '</' + (k.link ? 'a' : 'div') + '>';
    }
    function sparks(root, items, dark, list) {
        $(root).find('.pd-k').each(function (i) {
            var k = items[i], el = $(this).find('.pd-ks')[0];
            if (!el || !k.spark) return;
            var c = echarts.init(el, null, {renderer: 'svg'});
            var col = k.good === 'down' ? '#7c3aed' : '#0f766e';
            c.setOption({animation: false, grid: {left: 0, right: 0, top: 2, bottom: 0}, xAxis: {type: 'category', show: false, boundaryGap: false}, yAxis: {type: 'value', show: false},
                series: [{type: 'line', data: k.spark, smooth: true, symbol: 'none', lineStyle: {width: 2, color: dark ? '#2dd4bf' : col},
                    areaStyle: {color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [{offset: 0, color: dark ? 'rgba(45,212,191,.35)' : 'rgba(15,118,110,.18)'}, {offset: 1, color: 'rgba(15,118,110,0)'}])}}]});
            list.push({el: el, chart: c});
        });
    }
    function alertsHtml(w) {
        if (!w.items.length) return '<div class="pd-empty"><i class="fa fa-check-circle" style="color:#12b76a"></i> ' + esc(w.empty || '') + '</div>';
        return '<ul class="pd-al">' + w.items.map(function (a) {
            return '<li><span class="pd-dot ' + esc(a.level) + '"></span><div>' + (a.url ? '<a href="' + esc(a.url) + '">' + esc(a.text) + '</a>' : '<a>' + esc(a.text) + '</a>') +
                (a.sub ? '<small>' + esc(a.sub) + '</small>' : '') + '</div></li>';
        }).join('') + '</ul>';
    }

    /* ---------- drawing a chart into an element ---------- */
    function draw(el, w, dark, list) {
        if (w.type === 'hbars' && !dark) el.style.height = Math.max(140, Math.min(360, w.items.length * 34 + 24)) + 'px';
        var c = echarts.init(el, null, {renderer: 'canvas'});
        w._narrow = el.clientWidth < 460;
        w._cw = el.clientWidth;
        c.setOption(OPT[w.type](w, dark));
        c.on('click', function (p) {
            var url = null;
            if (w.drill && w.drill[p.dataIndex]) url = w.drill[p.dataIndex];
            else if (w.items && w.items[p.dataIndex] && w.items[p.dataIndex].url) url = w.items[p.dataIndex].url;
            if (url) window.location.href = url;
        });
        list.push({el: el, chart: c});
        return c;
    }

    function widgetHtml(w, i) {
        var size = 'pd-s' + (w.size || 1);
        if (w.type === 'kpis') return '<div class="pd-w pd-bare ' + size + '" data-w="' + i + '"><div class="pd-kpis">' + w.items.map(kpiHtml).join('') + '</div></div>';
        var menu = '';
        var chart = !!OPT[w.type];
        if (chart || w.link) {
            menu = '<div class="pd-wm"><button type="button" class="pd-wmb" aria-label="…"><i class="fa fa-ellipsis-v"></i></button><div class="pd-menu">' +
                (chart ? '<a data-act="tbl">' + esc(L.see_figures) + '</a><a data-act="png">' + esc(L.save_png) + '</a>' : '') +
                (w.link ? '<a href="' + esc(w.link) + '">' + esc(L.open) + '</a>' : '') + '</div></div>';
        }
        var body;
        if (w.type === 'alerts') body = alertsHtml(w);
        else if (w.type === 'table') body = w.rows.length ? '<div class="pd-tbl on" style="max-height:none;border:0">' + tableHtml(w) + '</div>' : '<div class="pd-empty">' + esc(L.no_data) + '</div>';
        else if (isEmpty(w)) body = '<div class="pd-empty">' + esc(L.no_data) + '</div>';
        else body = '<div class="pd-c"></div><div class="pd-tbl"></div>';
        return '<div class="pd-w ' + size + '" data-w="' + i + '" id="pd_w_' + esc(w.id) + '"><div class="pd-wh"><div><div class="pd-wt">' + esc(w.title) + '</div>' +
            (w.sub ? '<div class="pd-ws">' + esc(w.sub) + '</div>' : '') + '</div>' + menu + '</div>' + body + '</div>';
    }

    function render(data) {
        dispose(charts);
        widgets = data.widgets || [];
        period = data.period;
        var g = document.getElementById('pd_grid');
        g.innerHTML = widgets.map(widgetHtml).join('');
        widgets.forEach(function (w, i) {
            var box = g.querySelector('[data-w="' + i + '"]');
            if (w.type === 'kpis') { sparks(box, w.items, false, charts); return; }
            var el = box.querySelector('.pd-c');
            if (el && OPT[w.type]) draw(el, w, false, charts);
        });
        $('#pd_at').text(tr('updated', {time: data.at}));
    }

    function dispose(list) {
        list.forEach(function (x) { try { x.chart.dispose(); } catch (e) {} });
        list.length = 0;
    }

    function load(fresh) {
        var q = $.extend({}, C.query || {});
        if (fresh) q.fresh = 1;
        return $.ajax({url: C.data, data: q, dataType: 'json'}).done(function (d) {
            render(d);
            if ($('#pd_show').hasClass('on')) slide(cur);
            else if (C.tv && !tvStarted) { tvStarted = true; present(); }
        }).fail(function () {
            $('#pd_grid').html('<div class="pd-err pd-s4">' + esc(L.error) + '</div>');
        });
    }

    /* ---------- presentation / TV ---------- */
    var cur = 0, timer = null, slides = [], tvStarted = false;
    function buildSlides() {
        slides = [];
        widgets.forEach(function (w, i) {
            if (w.type === 'table') return;
            if (w.type === 'alerts' || w.type === 'kpis' || !isEmpty(w)) slides.push(i);
        });
    }
    function slide(n) {
        buildSlides();
        if (!slides.length) return;
        cur = (n + slides.length) % slides.length;
        dispose(showCharts);
        var w = widgets[slides[cur]], sb = document.getElementById('pd_sb');
        $('#pd_st').text(w.type === 'kpis' ? (period ? period.label : '') : w.title + (w.sub ? ' · ' + w.sub : ''));
        if (w.type === 'kpis') {
            sb.innerHTML = '<div class="pd-kpis">' + w.items.map(kpiHtml).join('') + '</div>';
            sparks(sb, w.items, true, showCharts);
        } else if (w.type === 'alerts') {
            sb.innerHTML = '<div style="margin:auto 0;max-width:1100px">' + alertsHtml(w) + '</div>';
        } else {
            sb.innerHTML = '<div class="pd-c"></div>';
            draw(sb.querySelector('.pd-c'), w, true, showCharts);
        }
        $('#pd_sn').text(tr('slide_of', {n: cur + 1, of: slides.length}));
        $('#pd_sat').text(period && period.compare_label ? tr('vs', {dates: period.compare_label}) : '');
        $('#pd_dots').html(slides.map(function (s, i) { return '<i data-n="' + i + '" class="' + (i === cur ? 'on' : '') + '"></i>'; }).join(''));
        schedule();
    }
    function schedule() {
        clearTimeout(timer);
        if ($('#pd_auto').is(':checked') && $('#pd_show').hasClass('on')) timer = setTimeout(function () { slide(cur + 1); }, C.tv ? 15000 : 12000);
    }
    function present() {
        $('#pd_show').addClass('on').attr('aria-hidden', 'false');
        $('body').css('overflow', 'hidden');
        var el = document.documentElement;
        if (el.requestFullscreen && !C.tv) el.requestFullscreen().catch(function () {});
        slide(0);
    }
    function exitShow() {
        clearTimeout(timer);
        dispose(showCharts);
        $('#pd_show').removeClass('on').attr('aria-hidden', 'true');
        $('body').css('overflow', '');
        if (document.fullscreenElement && document.exitFullscreen) document.exitFullscreen().catch(function () {});
    }

    /* ---------- events ---------- */
    $(function () {
        if (typeof echarts === 'undefined') return;
        load(false);

        $('#pd_custom_btn').on('click', function () { $('#pd_custom').toggleClass('on'); });
        $('[data-pd-go]').on('change', function () {
            var q = $.extend({}, C.query || {});
            q[$(this).data('pd-go')] = $(this).val();
            if (!q.location_id) delete q.location_id;
            window.location.href = window.location.pathname + '?' + $.param(q);
        });
        $('#pd_refresh').on('click', function () {
            var b = $(this).prop('disabled', true).find('i').addClass('fa-spin').end();
            load(true).always(function () { b.prop('disabled', false).find('i').removeClass('fa-spin'); });
        });
        $('#pd_print').on('click', function () { window.print(); });
        $('#pd_present').on('click', present);
        $('#pd_exit').on('click', exitShow);
        $('#pd_next').on('click', function () { slide(cur + 1); });
        $('#pd_prev').on('click', function () { slide(cur - 1); });
        $('#pd_auto').on('change', schedule);
        $('#pd_dots').on('click', 'i', function () { slide(+$(this).data('n')); });
        $(document).on('keydown', function (e) {
            if (!$('#pd_show').hasClass('on')) return;
            if (e.key === 'ArrowRight' || e.key === 'PageDown' || e.key === ' ') { e.preventDefault(); slide(cur + 1); }
            else if (e.key === 'ArrowLeft' || e.key === 'PageUp') { e.preventDefault(); slide(cur - 1); }
            else if (e.key === 'Escape') exitShow();
        });
        document.addEventListener('fullscreenchange', function () {
            if (!document.fullscreenElement && $('#pd_show').hasClass('on') && !C.tv) exitShow();
            showCharts.forEach(function (x) { x.chart.resize(); });
        });

        // widget menu: the figures, a picture
        $('#pd_grid').on('click', '.pd-wmb', function (e) {
            e.stopPropagation();
            var m = $(this).next('.pd-menu');
            $('.pd-menu').not(m).removeClass('on');
            m.toggleClass('on');
        });
        $(document).on('click', function () { $('.pd-menu').removeClass('on'); });
        $('#pd_grid').on('click', '.pd-menu a[data-act]', function (e) {
            e.preventDefault();
            var box = $(this).closest('.pd-w'), w = widgets[+box.data('w')], act = $(this).data('act');
            if (act === 'tbl') {
                var t = box.find('.pd-tbl');
                if (!t.html()) t.html(tableHtml(w));
                t.toggleClass('on');
                $(this).text(t.hasClass('on') ? L.hide_figures : L.see_figures);
            } else if (act === 'png') {
                var el = box.find('.pd-c')[0], x = charts.filter(function (c) { return c.el === el; })[0];
                if (!x) return;
                var a = document.createElement('a');
                a.href = x.chart.getDataURL({type: 'png', pixelRatio: 2, backgroundColor: '#fff'});
                a.download = (w.title || w.id).replace(/[^\w\- ]+/g, '').trim() + '.png';
                document.body.appendChild(a);
                a.click();
                a.remove();
            }
            $('.pd-menu').removeClass('on');
        });

        var rt;
        $(window).on('resize', function () {
            clearTimeout(rt);
            rt = setTimeout(function () { charts.concat(showCharts).forEach(function (x) { x.chart.resize(); }); }, 120);
        });
        // the sidebar toggle changes the width without a window resize
        $(document).on('click', '.sidebar-toggle, [data-toggle="push-menu"]', function () {
            setTimeout(function () { charts.forEach(function (x) { x.chart.resize(); }); }, 350);
        });
        window.addEventListener('beforeprint', function () { charts.forEach(function (x) { x.chart.resize(); }); });

        // TV screen: presentation on its own, new figures every 5 minutes
        if (C.tv) {
            setInterval(function () { load(true); }, 300000);
        }
    });
})();
