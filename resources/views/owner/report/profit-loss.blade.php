@extends('owner.layouts.app')

@php
    $r = $report;
    $t = $r['totals'];
    $p = $t['prev'];
    $change = function ($now, $before, $lowerIsBetter = false) {
        if ((float) $before == 0.0) {
            return null;
        }
        $pct = round(($now - $before) / abs($before) * 100, 1);
        $good = $lowerIsBetter ? $pct <= 0 : $pct >= 0;
        return ['pct' => $pct, 'good' => $good];
    };
    $cIncome = $change($t['income'], $p['income']);
    $cExpenses = $change($t['expenses'], $p['expenses'], true);
    $cNet = $change($t['net'], $p['net']);
@endphp

@section('content')
    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">
                <div class="page-content-wrapper bg-white p-30 radius-20">
                    <div class="row">
                        <div class="col-12">
                            <div class="page-title-box d-sm-flex align-items-center justify-content-between border-bottom mb-20">
                                <div class="page-title-left">
                                    <h3 class="mb-sm-0">{{ $pageTitle }}</h3>
                                </div>
                                <div class="page-title-right">
                                    <ol class="breadcrumb mb-0">
                                        <li class="breadcrumb-item"><a href="{{ route('owner.dashboard') }}">{{ __('Dashboard') }}</a></li>
                                        <li class="breadcrumb-item">{{ __('Report') }}</li>
                                        <li class="breadcrumb-item active" aria-current="page">{{ $pageTitle }}</li>
                                    </ol>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="cx-pl">
                        <form class="cx-pl-filters" method="get" action="{{ route('owner.reports.loss-profit.by.month') }}" id="cxPlForm">
                            {{-- Keeps the chosen period when the property changes; the Apply button's period=custom comes later and wins. --}}
                            <input type="hidden" name="period" value="{{ $period }}">
                            <div class="cx-seg" role="group" aria-label="{{ __('Period') }}">
                                @foreach ($presets as $key => [$label])
                                    <a href="{{ route('owner.reports.loss-profit.by.month', array_filter(['period' => $key, 'property_id' => $r['property_id']])) }}"
                                        class="cx-seg__link {{ $period === $key ? 'is-on' : '' }}" @if ($period === $key) aria-current="true" @endif>{{ $label }}</a>
                                @endforeach
                                <button type="button" class="cx-seg__link {{ $period === 'custom' ? 'is-on' : '' }}" id="cxPlCustomBtn"
                                    aria-expanded="{{ $period === 'custom' ? 'true' : 'false' }}" aria-controls="cxPlCustom">{{ __('Custom') }}</button>
                            </div>
                            <div class="cx-pl-custom" id="cxPlCustom" @if ($period !== 'custom') hidden @endif>
                                <label>{{ __('From') }} <input type="date" name="from" value="{{ $r['from']->toDateString() }}"></label>
                                <label>{{ __('To') }} <input type="date" name="to" value="{{ $r['to']->toDateString() }}"></label>
                                <button type="submit" name="period" value="custom" class="cx-btn cx-btn--ghost">{{ __('Apply') }}</button>
                            </div>
                            <label class="cx-select">
                                <span class="visually-hidden">{{ __('Property') }}</span>
                                <span class="iconify" data-icon="solar:buildings-2-linear"></span>
                                <select name="property_id" onchange="this.form.submit()">
                                    <option value="">{{ __('All properties') }}</option>
                                    @foreach ($properties as $pid => $pname)
                                        <option value="{{ $pid }}" @selected($r['property_id'] == $pid)>{{ $pname }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <div class="cx-pl-export">
                                <a class="cx-btn cx-btn--ghost" href="{{ route('owner.reports.loss-profit.excel', $query) }}">
                                    <span class="iconify" data-icon="solar:file-download-linear"></span>{{ __('Excel') }}</a>
                                <a class="cx-btn cx-btn--ghost" href="{{ route('owner.reports.loss-profit.print', $query + ['print' => 1]) }}" target="_blank" rel="noopener">
                                    <span class="iconify" data-icon="solar:printer-minimalistic-linear"></span>{{ __('PDF / Print') }}</a>
                            </div>
                        </form>

                        <p class="cx-pl-range">
                            {{ $r['from']->format('d M Y') }} – {{ $r['to']->format('d M Y') }} · {{ $r['property_name'] ?: __('All properties') }}
                        </p>

                        <section class="cx-kpis" aria-label="{{ __('Key figures') }}">
                            <div class="cx-kpi">
                                <span class="cx-kpi__label">{{ __('Rent received') }}</span>
                                <strong class="cx-kpi__value">{{ cxMoney($t['income']) }}</strong>
                                @include('owner.report.partials.pl-change', ['c' => $cIncome, 'before' => $p['income']])
                            </div>
                            <div class="cx-kpi">
                                <span class="cx-kpi__label">{{ __('Expenses') }}</span>
                                <strong class="cx-kpi__value">{{ cxMoney($t['expenses']) }}</strong>
                                @include('owner.report.partials.pl-change', ['c' => $cExpenses, 'before' => $p['expenses']])
                            </div>
                            <div class="cx-kpi cx-kpi--{{ $t['net'] < 0 ? 'loss' : 'profit' }}">
                                <span class="cx-kpi__label">{{ $t['net'] < 0 ? __('Net loss') : __('Net profit') }}</span>
                                <strong class="cx-kpi__value">{{ cxMoney($t['net']) }}</strong>
                                <span class="cx-kpi__note">
                                    @if ($t['margin'] !== null){{ __(':m% margin', ['m' => $t['margin']]) }} · @endif{{ __(':a a month on average', ['a' => cxMoney($t['avg_net'])]) }}
                                </span>
                            </div>
                            <div class="cx-kpi">
                                <span class="cx-kpi__label">{{ __('Collection rate') }}</span>
                                <strong class="cx-kpi__value">{{ $t['collection_rate'] !== null ? $t['collection_rate'] . '%' : '—' }}</strong>
                                <span class="cx-kpi__bar"><span style="width: {{ $t['collection_rate'] ?? 0 }}%"></span></span>
                                <span class="cx-kpi__note">{{ __(':u of :b billed still unpaid', ['u' => cxMoney($t['unpaid']), 'b' => cxMoney($t['billed'])]) }}</span>
                            </div>
                        </section>

                        @if ($r['insights'])
                            <section class="cx-panel" aria-labelledby="cxPlInsights">
                                <h3 class="cx-panel__title" id="cxPlInsights"><span class="iconify" data-icon="solar:lightbulb-bolt-linear"></span>{{ __('What this means') }}</h3>
                                <ul class="cx-insight-list">
                                    @foreach ($r['insights'] as $in)
                                        <li class="cx-insight cx-insight--{{ $in['tone'] }}"><span class="iconify" data-icon="{{ $in['icon'] }}"></span><span>{{ $in['text'] }}</span></li>
                                    @endforeach
                                </ul>
                            </section>
                        @endif

                        <section class="cx-panel">
                            <div class="cx-panel__head">
                                <div>
                                    <h3 class="cx-panel__title">{{ __('Money in and out each month') }}</h3>
                                    <p class="cx-panel__sub">{{ __('Rent received and expenses side by side. Hover a month to see the net.') }}</p>
                                </div>
                            </div>
                            <div id="cxPlChart" class="cx-chart" role="img" aria-label="{{ __('Rent received and expenses by month') }}"></div>
                        </section>

                        <section class="cx-panel">
                            <div class="cx-panel__head">
                                <div>
                                    <h3 class="cx-panel__title">{{ __('Monthly statement') }}</h3>
                                    <p class="cx-panel__sub">{{ __('Billed is rent invoiced that month; received is money that came in that month, whichever invoice it paid.') }}</p>
                                </div>
                            </div>
                            <div class="cx-table-wrap">
                                <table class="cx-table cx-pl-table">
                                    <thead>
                                        <tr>
                                            <th>{{ __('Month') }}</th>
                                            <th class="text-end">{{ __('Rent billed') }}</th>
                                            <th class="text-end">{{ __('Still unpaid') }}</th>
                                            <th class="text-end">{{ __('Rent received') }}</th>
                                            <th class="text-end">{{ __('Expenses') }}</th>
                                            <th class="text-end">{{ __('Net') }}</th>
                                            <th class="text-end">{{ __('Margin') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach (array_reverse($r['series']) as $row)
                                            <tr>
                                                <td class="nowrap">{{ $row['label'] }}</td>
                                                <td class="text-end cx-num">{{ cxMoney($row['billed']) }}</td>
                                                <td class="text-end cx-num {{ $row['unpaid'] > 0 ? 'cx-text-warning' : 'cx-muted' }}">{{ cxMoney($row['unpaid']) }}</td>
                                                <td class="text-end cx-num">{{ cxMoney($row['income']) }}</td>
                                                <td class="text-end cx-num">{{ cxMoney($row['expenses']) }}</td>
                                                <td class="text-end cx-num cx-pl-net {{ $row['net'] < 0 ? 'is-loss' : '' }}">{{ cxMoney($row['net']) }}</td>
                                                <td class="text-end cx-num cx-muted">{{ $row['margin'] !== null ? $row['margin'] . '%' : '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <th>{{ __('Total') }}</th>
                                            <th class="text-end cx-num">{{ cxMoney($t['billed']) }}</th>
                                            <th class="text-end cx-num">{{ cxMoney($t['unpaid']) }}</th>
                                            <th class="text-end cx-num">{{ cxMoney($t['income']) }}</th>
                                            <th class="text-end cx-num">{{ cxMoney($t['expenses']) }}</th>
                                            <th class="text-end cx-num cx-pl-net {{ $t['net'] < 0 ? 'is-loss' : '' }}">{{ cxMoney($t['net']) }}</th>
                                            <th class="text-end cx-num">{{ $t['margin'] !== null ? $t['margin'] . '%' : '—' }}</th>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </section>

                        <div class="cx-pl-grid">
                            <section class="cx-panel">
                                <div class="cx-panel__head">
                                    <div>
                                        <h3 class="cx-panel__title">{{ __('By property') }}</h3>
                                        <p class="cx-panel__sub">{{ __('Which buildings earn the most after costs.') }}</p>
                                    </div>
                                </div>
                                @if (!$r['by_property'])
                                    <p class="cx-chart-empty">{{ __('No data for this selection yet.') }}</p>
                                @else
                                    <div class="cx-table-wrap">
                                        <table class="cx-table">
                                            <thead>
                                                <tr>
                                                    <th>{{ __('Property') }}</th>
                                                    <th class="text-end">{{ __('Received') }}</th>
                                                    <th class="text-end">{{ __('Expenses') }}</th>
                                                    <th class="text-end">{{ __('Net') }}</th>
                                                    <th class="text-end">{{ __('Unpaid') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($r['by_property'] as $row)
                                                    <tr>
                                                        <td>
                                                            @if ($row['id'] && $properties->has($row['id']))
                                                                <a href="{{ route('owner.reports.loss-profit.by.month', array_filter(['period' => $period, 'from' => $query['from'] ?? null, 'to' => $query['to'] ?? null, 'property_id' => $row['id']])) }}">{{ $row['name'] }}</a>
                                                            @else
                                                                {{ $row['name'] }}
                                                            @endif
                                                            @if ($row['units'])
                                                                <span class="cx-pl-sub">{{ __(':o of :u units let', ['o' => $row['occupied'], 'u' => $row['units']]) }}</span>
                                                            @endif
                                                        </td>
                                                        <td class="text-end cx-num">{{ cxMoney($row['income']) }}</td>
                                                        <td class="text-end cx-num">{{ cxMoney($row['expenses']) }}</td>
                                                        <td class="text-end cx-num cx-pl-net {{ $row['net'] < 0 ? 'is-loss' : '' }}">{{ cxMoney($row['net']) }}</td>
                                                        <td class="text-end cx-num {{ $row['unpaid'] > 0 ? 'cx-text-warning' : 'cx-muted' }}">{{ cxMoney($row['unpaid']) }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endif
                            </section>

                            <section class="cx-panel">
                                <div class="cx-panel__head">
                                    <div>
                                        <h3 class="cx-panel__title">{{ __('Where the money went') }}</h3>
                                        <p class="cx-panel__sub">{{ __('Expenses by type.') }} <a class="cx-link" href="{{ route('owner.expense.index') }}">{{ __('See all expenses') }}</a></p>
                                    </div>
                                </div>
                                @if (!$r['by_type'])
                                    <p class="cx-chart-empty">{{ __('No expenses recorded in this period.') }}</p>
                                @else
                                    <ul class="cx-pl-types">
                                        @foreach ($r['by_type'] as $row)
                                            <li>
                                                <div class="cx-pl-types__row"><span>{{ $row['name'] }}</span><b class="cx-num">{{ cxMoney($row['total']) }}</b><span class="cx-muted cx-num">{{ $row['share'] }}%</span></div>
                                                <span class="cx-pl-types__bar"><span style="width: {{ $row['share'] }}%"></span></span>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </section>
                        </div>

                        <p class="cx-pl-foot">
                            {{ __('How this is worked out: income is rent actually received in the period (cash basis); expenses are the costs recorded under Expenses. Rent that is billed but not yet paid is not counted as income.') }}
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script src="{{ asset('assets/libs/apexcharts/apexcharts.min.js') }}"></script>
    <script>
        window.CX_CHART_CFG = { symbol: @json(getCurrencySymbol()), placement: @json(getCurrencyPlacement()) };
    </script>
    <script src="{{ asset('assets/js/calyx-charts.js') }}?v={{ @filemtime(public_path('assets/js/calyx-charts.js')) }}"></script>
    <script>
        (function () {
            var btn = document.getElementById('cxPlCustomBtn'), box = document.getElementById('cxPlCustom');
            btn.addEventListener('click', function () {
                box.hidden = !box.hidden;
                btn.setAttribute('aria-expanded', box.hidden ? 'false' : 'true');
                if (!box.hidden) box.querySelector('input').focus();
            });

            if (!window.CxCharts) return;
            var rows = @json($r['series']);
            var t = { received: @json(__('Rent received')), expenses: @json(__('Expenses')), net: @json(__('Net')), noData: @json(__('No data for this selection yet.')) };
            var host = document.getElementById('cxPlChart');
            if (!rows.some(function (r) { return r.income || r.expenses; })) {
                host.outerHTML = '<p class="cx-chart-empty">' + t.noData + '</p>';
                return;
            }
            var money = CxCharts.money;
            function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]; }); }
            function row(color, name, value) {
                return '<div class="cx-tip__row"><i style="background:' + color + '"></i><span>' + esc(name) + '</span><b>' + value + '</b></div>';
            }
            CxCharts.make('#cxPlChart', function (p) {
                return {
                    chart: { type: 'bar', height: 300 },
                    colors: [p.series[0], p.series[2]],
                    series: [
                        { name: t.received, data: rows.map(function (r) { return r.income; }) },
                        { name: t.expenses, data: rows.map(function (r) { return r.expenses; }) }
                    ],
                    xaxis: { categories: rows.map(function (r) { return r.short; }), labels: { rotate: -45, rotateAlways: rows.length > 8 } },
                    plotOptions: { bar: { columnWidth: rows.length > 12 ? '78%' : '60%', borderRadius: 4, borderRadiusApplication: 'end' } },
                    stroke: { show: true, width: 2, colors: [p.surface] },
                    tooltip: {
                        shared: true, intersect: false,
                        custom: function (o) {
                            var r = rows[o.dataPointIndex];
                            if (!r) return '';
                            return '<div class="cx-tip"><strong>' + esc(r.label) + '</strong>' +
                                row(p.series[0], t.received, money(r.income)) +
                                row(p.series[2], t.expenses, money(r.expenses)) +
                                '<div class="cx-tip__total"><span>' + esc(t.net) + '</span><b>' + money(r.net) + '</b></div></div>';
                        }
                    }
                };
            });
        })();
    </script>
@endpush
