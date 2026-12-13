/* Calyx charts: shared ApexCharts setup.
 * Colours come from CSS custom properties (--cx-series-*, --cx-age-*) so
 * light and dark each use their own validated steps; charts re-render when
 * the theme toggles. */
(function () {
    "use strict";
    var root = document.documentElement;
    var charts = [];

    function css(name) {
        return getComputedStyle(root).getPropertyValue(name).trim();
    }

    function palette() {
        return {
            series: [css("--cx-series-1"), css("--cx-series-2"), css("--cx-series-3")],
            age: [css("--cx-age-1"), css("--cx-age-2"), css("--cx-age-3"), css("--cx-age-4")],
            text: css("--cx-heading"),
            muted: css("--cx-muted"),
            grid: css("--cx-chart-grid"),
            axis: css("--cx-chart-axis"),
            surface: css("--cx-surface"),
            font: css("--cx-font") || "inherit",
            dark: root.getAttribute("data-theme") === "dark"
        };
    }

    var cfg = window.CX_CHART_CFG || {};

    /* short=true: 12k / 1.7m for axes; short="whole": no cents, for headline figures. */
    function money(v, short) {
        var n = Number(v) || 0;
        if (short === "whole") {
            var w = Math.round(n).toLocaleString();
            return cfg.placement === "after" ? w + " " + (cfg.symbol || "") : (cfg.symbol || "") + w;
        }
        var sym = cfg.symbol || "";
        var str;
        if (short && Math.abs(n) >= 1000000) str = (n / 1000000).toFixed(1).replace(/\.0$/, "") + "m";
        else if (short && Math.abs(n) >= 1000) str = Math.round(n / 1000) + "k";
        else str = n.toLocaleString(undefined, { minimumFractionDigits: short ? 0 : 2, maximumFractionDigits: short ? 0 : 2 });
        return cfg.placement === "after" ? str + " " + sym : sym + str;
    }

    /* Base options every chart shares: thin marks, recessive grid, themed tooltip. */
    function base(p) {
        return {
            chart: {
                fontFamily: p.font,
                foreColor: p.muted,
                background: "transparent",
                toolbar: { show: false },
                zoom: { enabled: false },
                animations: { enabled: true, easing: "easeout", speed: 450 }
            },
            theme: { mode: p.dark ? "dark" : "light" },
            grid: { borderColor: p.grid, strokeDashArray: 0, xaxis: { lines: { show: false } }, padding: { left: 6, right: 6 } },
            dataLabels: { enabled: false },
            legend: {
                show: true, position: "top", horizontalAlign: "left", fontSize: "13px",
                labels: { colors: p.muted }, markers: { width: 10, height: 10, radius: 3 },
                itemMargin: { horizontal: 10, vertical: 4 }
            },
            tooltip: { theme: p.dark ? "dark" : "light", style: { fontSize: "13px" } },
            xaxis: {
                axisBorder: { color: p.axis }, axisTicks: { color: p.axis },
                labels: { style: { colors: p.muted, fontSize: "12px" }, hideOverlappingLabels: true, rotate: 0 },
                crosshairs: { stroke: { color: p.axis, width: 1, dashArray: 0 } },
                tooltip: { enabled: false }
            },
            yaxis: {
                labels: { style: { colors: p.muted, fontSize: "12px" }, formatter: function (v) { return money(v, true); } }
            },
            states: { hover: { filter: { type: "darken", value: 0.88 } }, active: { filter: { type: "none" } } },
            stroke: { colors: [p.surface] }
        };
    }

    function merge(a, b) {
        var out = Array.isArray(a) ? a.slice() : Object.assign({}, a);
        Object.keys(b || {}).forEach(function (k) {
            var bv = b[k], av = out[k];
            if (bv && typeof bv === "object" && !Array.isArray(bv) && av && typeof av === "object" && !Array.isArray(av)) {
                out[k] = merge(av, bv);
            } else {
                out[k] = bv;
            }
        });
        return out;
    }

    /* build(p) returns the chart-specific options; it is called again on theme change. */
    function make(el, build) {
        if (typeof el === "string") el = document.querySelector(el);
        if (!el || typeof ApexCharts === "undefined") return null;
        var entry = { el: el, build: build, chart: null };
        entry.render = function () {
            if (entry.chart) entry.chart.destroy();
            var p = palette();
            entry.chart = new ApexCharts(el, merge(base(p), build(p)));
            entry.chart.render();
        };
        entry.render();
        charts.push(entry);
        return entry;
    }

    new MutationObserver(function (m) {
        if (m.some(function (r) { return r.attributeName === "data-theme"; })) {
            charts.forEach(function (c) { c.render(); });
        }
    }).observe(root, { attributes: true, attributeFilter: ["data-theme"] });

    window.CxCharts = { make: make, palette: palette, money: money, all: charts };
})();
