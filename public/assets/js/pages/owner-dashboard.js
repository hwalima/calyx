/* Owner dashboard: money charts, filters, debtors table, insights and AI review. */
(function () {
    "use strict";
    var D = window.CX_DASH;
    if (!D || !window.CxCharts) return;
    var t = D.t, money = CxCharts.money, data = D.data;
    var charts = {};

    function esc(s) {
        return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) {
            return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
        });
    }
    function labels() { return data.series.map(function (r) { return r.short || r.label; }); }
    function col(k) { return data.series.map(function (r) { return r[k]; }); }
    function empty(el, show) {
        var host = document.querySelector(el);
        if (!host) return;
        var note = host.parentNode.querySelector(".cx-chart-empty");
        if (show && !note) {
            note = document.createElement("p");
            note.className = "cx-chart-empty";
            note.textContent = t.noData;
            host.parentNode.insertBefore(note, host);
        }
        if (note) note.hidden = !show;
        host.hidden = !!show;
    }

    /* ---------- Charts ---------- */
    function billed(p) {
        return {
            chart: { type: "bar", height: 300, stacked: true },
            colors: [p.series[0], p.series[1]],
            series: [
                { name: t.paid, data: data.series.map(function (r) { return Math.max(r.billed - r.unpaid, 0); }) },
                { name: t.unpaid, data: col("unpaid") }
            ],
            xaxis: { categories: labels(), labels: { rotate: -45, rotateAlways: data.series.length > 14 } },
            plotOptions: { bar: { columnWidth: data.series.length > 12 ? "78%" : "58%", borderRadius: 4, borderRadiusApplication: "end", borderRadiusWhenStacked: "last" } },
            stroke: { show: true, width: 2, colors: [p.surface] },
            tooltip: {
                shared: true, intersect: false,
                custom: function (o) {
                    var r = data.series[o.dataPointIndex];
                    if (!r) return "";
                    return '<div class="cx-tip"><strong>' + esc(r.label) + "</strong>" +
                        row(p.series[0], t.paid, money(r.billed - r.unpaid)) +
                        row(p.series[1], t.unpaid, money(r.unpaid)) +
                        '<div class="cx-tip__total"><span>' + esc(t.billed) + "</span><b>" + money(r.billed) + "</b></div>" +
                        (r.collection_rate !== null ? '<div class="cx-tip__muted">' + r.collection_rate + "% " + esc(t.rate.toLowerCase()) + "</div>" : "") +
                        "</div>";
                }
            }
        };
    }
    function row(color, name, value) {
        return '<div class="cx-tip__row"><i style="background:' + color + '"></i><span>' + esc(name) + "</span><b>" + value + "</b></div>";
    }

    function cash(p) {
        return {
            chart: { type: "bar", height: 280 },
            colors: [p.series[0], p.series[2]],
            series: [{ name: t.collected, data: col("collected") }, { name: t.expenses, data: col("expenses") }],
            xaxis: { categories: labels(), labels: { rotate: -45, rotateAlways: data.series.length > 6, style: { fontSize: "11px" } } },
            plotOptions: { bar: { columnWidth: "70%", borderRadius: 3, borderRadiusApplication: "end" } },
            stroke: { show: true, width: 2, colors: [p.surface] },
            tooltip: {
                shared: true, intersect: false,
                custom: function (o) {
                    var r = data.series[o.dataPointIndex];
                    if (!r) return "";
                    return '<div class="cx-tip"><strong>' + esc(r.label) + "</strong>" +
                        row(p.series[0], t.collected, money(r.collected)) +
                        row(p.series[2], t.expenses, money(r.expenses)) +
                        '<div class="cx-tip__total"><span>' + esc(t.net) + "</span><b>" + money(r.collected - r.expenses) + "</b></div></div>";
                }
            }
        };
    }

    function arrears(p) {
        var rows = data.arrears_by_property;
        return {
            chart: {
                type: "bar", height: Math.max(180, rows.length * 46 + 40),
                events: {
                    dataPointSelection: function (e, ctx, o) { var r = rows[o.dataPointIndex]; if (r) window.location = r.url; },
                    dataPointMouseEnter: function (e) { if (e && e.target) e.target.style.cursor = "pointer"; }
                }
            },
            colors: [p.series[1]],
            series: [{ name: t.unpaid, data: rows.map(function (r) { return r.amount; }) }],
            xaxis: { categories: rows.map(function (r) { return r.name; }), tickAmount: 4, labels: { formatter: function (v) { return money(v, true); } } },
            yaxis: { labels: { formatter: function (v, o) { var r = rows[o && o.dataPointIndex !== undefined ? o.dataPointIndex : -1]; return r ? [r.name, money(r.amount, true)] : v; }, maxWidth: 170, style: { colors: p.text, fontSize: "13px" } } },
            plotOptions: { bar: { horizontal: true, barHeight: "56%", borderRadius: 4, borderRadiusApplication: "end" } },
            grid: { xaxis: { lines: { show: true } }, yaxis: { lines: { show: false } } },
            legend: { show: false },
            tooltip: {
                custom: function (o) {
                    var r = rows[o.dataPointIndex];
                    return r ? '<div class="cx-tip"><strong>' + esc(r.name) + "</strong>" + row(p.series[1], t.unpaid, money(r.amount)) +
                        '<div class="cx-tip__muted">' + r.invoices + " " + esc(t.invoices) + "</div></div>" : "";
                }
            }
        };
    }

    function ageing(p) {
        var keys = ["d30", "d60", "d90", "d90plus"];
        var vals = keys.map(function (k) { return data.ageing[k]; });
        return {
            chart: { type: "bar", height: 240 },
            colors: p.age,
            series: [{ name: t.unpaid, data: vals }],
            xaxis: { categories: keys.map(function (k) { return t[k]; }) },
            plotOptions: { bar: { distributed: true, columnWidth: "56%", borderRadius: 4, borderRadiusApplication: "end", dataLabels: { position: "top" } } },
            dataLabels: { enabled: true, offsetY: -20, style: { colors: [p.text], fontSize: "12px", fontWeight: 600 }, formatter: function (v) { return v ? money(v, true) : ""; } },
            legend: { show: false },
            tooltip: { y: { formatter: function (v) { return money(v); } }, x: { show: true } }
        };
    }

    function expenses(p) {
        var rows = data.expense_types.slice(0, 6);
        var rest = data.expense_types.slice(6).reduce(function (s, r) { return s + r.total; }, 0);
        if (rest > 0) rows.push({ name: "Other", total: rest });
        return {
            chart: { type: "bar", height: Math.max(200, rows.length * 54 + 40) },
            colors: [p.series[2]],
            series: [{ name: t.expenses, data: rows.map(function (r) { return r.total; }) }],
            xaxis: { categories: rows.map(function (r) { return r.name; }), tickAmount: 4, labels: { formatter: function (v) { return money(v, true); } } },
            yaxis: { labels: { formatter: function (v, o) { var r = rows[o && o.dataPointIndex !== undefined ? o.dataPointIndex : -1]; return r ? [r.name, money(r.total, true)] : v; }, maxWidth: 170, style: { colors: p.text, fontSize: "13px" } } },
            plotOptions: { bar: { horizontal: true, barHeight: "56%", borderRadius: 4, borderRadiusApplication: "end" } },
            grid: { xaxis: { lines: { show: true } }, yaxis: { lines: { show: false } } },
            legend: { show: false },
            tooltip: { y: { formatter: function (v) { return money(v); } } }
        };
    }

    function drawAll() {
        Object.keys(charts).forEach(function (k) { if (charts[k] && charts[k].chart) charts[k].chart.destroy(); });
        CxCharts.all.length = 0;
        var hasSeries = data.series.some(function (r) { return r.billed || r.collected || r.expenses; });
        empty("#chartBilled", !hasSeries); empty("#chartCash", !hasSeries);
        empty("#chartArrears", !data.arrears_by_property.length);
        empty("#chartAgeing", !data.kpis.arrears);
        empty("#chartExpenses", !data.expense_types.length);
        charts.billed = hasSeries ? CxCharts.make("#chartBilled", billed) : null;
        charts.cash = hasSeries ? CxCharts.make("#chartCash", cash) : null;
        charts.arrears = data.arrears_by_property.length ? CxCharts.make("#chartArrears", arrears) : null;
        charts.ageing = data.kpis.arrears ? CxCharts.make("#chartAgeing", ageing) : null;
        charts.expenses = data.expense_types.length ? CxCharts.make("#chartExpenses", expenses) : null;
        billedTable();
    }

    function billedTable() {
        var host = document.getElementById("billedTable");
        if (!host) return;
        var html = '<table class="cx-table"><thead><tr><th>Month</th><th class="text-end">' + esc(t.billed) + '</th><th class="text-end">' + esc(t.paid) +
            '</th><th class="text-end">' + esc(t.unpaid) + '</th><th class="text-end">' + esc(t.collected) + '</th><th class="text-end">' + esc(t.expenses) +
            '</th><th class="text-end">' + esc(t.rate) + "</th></tr></thead><tbody>";
        data.series.slice().reverse().forEach(function (r) {
            html += "<tr><td>" + esc(r.label) + '</td><td class="text-end cx-num">' + money(r.billed) + '</td><td class="text-end cx-num">' + money(r.billed - r.unpaid) +
                '</td><td class="text-end cx-num">' + money(r.unpaid) + '</td><td class="text-end cx-num">' + money(r.collected) + '</td><td class="text-end cx-num">' +
                money(r.expenses) + '</td><td class="text-end cx-num">' + (r.collection_rate === null ? "—" : r.collection_rate + "%") + "</td></tr>";
        });
        host.innerHTML = html + "</tbody></table>";
    }

    /* ---------- KPIs, debtors, insights ---------- */
    function kpis() {
        var k = data.kpis;
        set("collected_this_month", money(k.collected_this_month, "whole"));
        set("collection_rate", k.collection_rate === null ? "—" : k.collection_rate + "%");
        set("arrears", money(k.arrears, "whole"));
        set("occupancy", k.occupancy + "%");
        set("net_period", money(k.net_period, "whole"));
        note("arrears_tenants", k.arrears_tenants + " " + t.tenants);
        note("occupied", k.occupied + "/" + k.units + " " + t.units);
        note("period", "(" + data.months + "M)");
        var bar = document.querySelector('[data-kpi-bar="collection_rate"]');
        if (bar) bar.style.width = (k.collection_rate || 0) + "%";
        var d = document.querySelector('[data-kpi-note="delta"]');
        if (d) d.textContent = k.collected_last_month !== null ? t.lastMonth + " " + money(k.collected_last_month, "whole") : "";
    }
    function set(k, v) { var el = document.querySelector('[data-kpi="' + k + '"]'); if (el) el.textContent = v; }
    function note(k, v) { var el = document.querySelector('[data-kpi-note="' + k + '"]'); if (el) el.textContent = v; }

    function debtors() {
        var body = document.getElementById("cxDebtorRows");
        if (!body) return;
        if (!data.debtors.length) {
            body.innerHTML = '<tr><td colspan="6" class="text-center cx-muted py-4">' + esc(t.noArrears) + "</td></tr>";
            return;
        }
        var max = data.debtors[0].amount || 1;
        body.innerHTML = data.debtors.map(function (r) {
            return '<tr><td><a class="fw-semibold" href="' + esc(r.tenant_url) + '">' + esc(r.name) + "</a></td>" +
                '<td class="cx-muted">' + esc(r.where) + "</td>" +
                '<td class="text-end"><div class="cx-inline-bar"><span style="width:' + Math.round(r.amount / max * 100) + '%"></span></div><span class="cx-num fw-semibold">' + money(r.amount) + "</span></td>" +
                "<td>" + r.months + "</td><td>" + esc(r.oldest) + "</td>" +
                '<td class="text-end"><a class="cx-btn cx-btn--ghost cx-btn--sm" href="' + esc(r.statement_url) + '">' + esc(t.statement) + "</a></td></tr>";
        }).join("");
    }

    function insights(list) {
        var ul = document.getElementById("cxQuickInsights");
        if (!ul || !list) return;
        ul.innerHTML = list.map(function (q) {
            return '<li class="cx-insight cx-insight--' + esc(q.tone) + '"><span class="iconify" data-icon="' + esc(q.icon) + '"></span><span>' + esc(q.text) +
                (q.link ? ' <a class="cx-link" href="' + esc(q.link) + '">' + esc(q.link_text) + "</a>" : "") + "</span></li>";
        }).join("");
    }

    /* ---------- Filters ---------- */
    var state = { months: data.months, property: "" };
    var status = document.getElementById("cxDashStatus");
    function load() {
        var dash = document.getElementById("cxDash");
        dash.classList.add("is-loading");
        if (status) status.textContent = t.loading;
        fetch(D.url + "?months=" + state.months + "&property=" + encodeURIComponent(state.property), {
            headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" }, credentials: "same-origin"
        }).then(function (r) { if (!r.ok) throw r; return r.json(); }).then(function (j) {
            data = j.dash; kpis(); drawAll(); debtors(); insights(j.insights);
            if (status) status.textContent = "";
        }).catch(function () { if (status) status.textContent = t.noData; })
            .finally(function () { dash.classList.remove("is-loading"); });
    }
    var period = document.getElementById("cxDashPeriod");
    if (period) period.addEventListener("click", function (e) {
        var b = e.target.closest("button[data-months]");
        if (!b) return;
        period.querySelectorAll("button").forEach(function (x) { x.classList.toggle("is-on", x === b); x.setAttribute("aria-pressed", x === b ? "true" : "false"); });
        state.months = +b.getAttribute("data-months");
        load();
    });
    var prop = document.getElementById("cxDashProperty");
    if (prop) prop.addEventListener("change", function () { state.property = prop.value; load(); });

    document.querySelectorAll("[data-table-toggle]").forEach(function (b) {
        b.addEventListener("click", function () {
            var el = document.getElementById(b.getAttribute("data-table-toggle"));
            if (!el) return;
            el.hidden = !el.hidden;
            b.setAttribute("aria-expanded", !el.hidden);
        });
    });

    /* ---------- AI review ---------- */
    var aiBtn = document.getElementById("cxAiRun");
    if (aiBtn) aiBtn.addEventListener("click", function () {
        var out = document.getElementById("cxAiReport");
        var label = aiBtn.querySelector("span:last-child");
        var old = label.textContent;
        aiBtn.disabled = true; label.textContent = t.loading;
        out.classList.add("is-loading");
        var body = new FormData();
        body.append("_token", D.csrf);
        if (aiBtn.getAttribute("data-refresh") === "1") body.append("refresh", "1");
        fetch(D.aiUrl, { method: "POST", body: body, headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" }, credentials: "same-origin" })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j || !j.status || !j.data || !j.data.html) throw new Error(j && j.message);
                out.innerHTML = '<p class="cx-muted small mb-2">' + esc(j.data.generated_human || "") + '</p><div class="cx-ai-report__body"></div>';
                // The server renders markdown with raw HTML stripped, so this is safe to insert.
                out.querySelector(".cx-ai-report__body").innerHTML = j.data.html;
                aiBtn.setAttribute("data-refresh", "1");
                old = old && aiBtn.getAttribute("data-refresh") === "1" ? old.replace(/Generate/i, "Refresh") : old;
            })
            .catch(function (e) { out.insertAdjacentHTML("afterbegin", '<p class="cx-insight cx-insight--critical">' + esc((e && e.message) || t.aiFail) + "</p>"); })
            .finally(function () { aiBtn.disabled = false; label.textContent = old; out.classList.remove("is-loading"); });
    });

    kpis(); drawAll(); debtors();
})();
