@extends('owner.layouts.app')

@section('content')
    @php
        $cxName = $tenant ? trim($tenant->first_name . ' ' . $tenant->last_name) : null;
        $cxRent = $tenant->general_rent ?? $unit->general_rent;
        $cxAge = $ageing;
        $cxOverdue = $cxAge['d30'] + $cxAge['d60'] + $cxAge['d90'] + $cxAge['d90plus'];
    @endphp
    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">
                <div class="page-content-wrapper bg-white p-30 radius-20">
                    <div class="row">
                        <div class="col-12">
                            <div class="page-title-box d-sm-flex align-items-center justify-content-between border-bottom mb-20">
                                <div class="page-title-left">
                                    <h3 class="mb-sm-0">{{ $unit->unit_name }}</h3>
                                </div>
                                <div class="page-title-right">
                                    <ol class="breadcrumb mb-0">
                                        <li class="breadcrumb-item"><a href="{{ route('owner.dashboard') }}">{{ __('Dashboard') }}</a></li>
                                        <li class="breadcrumb-item"><a href="{{ route('owner.property.allProperty') }}">{{ __('Properties') }}</a></li>
                                        <li class="breadcrumb-item"><a href="{{ route('owner.property.show', $unit->property_id) }}">{{ $unit->property_name }}</a></li>
                                        <li class="breadcrumb-item active" aria-current="page">{{ $unit->unit_name }}</li>
                                    </ol>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="cx-prop">
                        <header class="cx-prop-hero">
                            <div class="cx-prop-hero__main">
                                <a class="cx-chip cx-chip--ink" href="{{ route('owner.property.show', $unit->property_id) }}">
                                    <span class="iconify" data-icon="solar:arrow-left-linear"></span>{{ $unit->property_name }}
                                </a>
                                <h2 class="cx-prop-hero__title">{{ $unit->unit_name }}</h2>
                                <p class="cx-prop-hero__address">
                                    @if ($tenant)
                                        <span class="iconify" data-icon="solar:user-rounded-bold-duotone"></span>{{ __('Let to :name', ['name' => $cxName]) }}
                                    @else
                                        <span class="iconify" data-icon="solar:home-2-bold-duotone"></span>{{ __('Vacant') }}
                                    @endif
                                </p>
                            </div>
                            <div class="cx-prop-hero__actions">
                                @if ($tenant)
                                    <a href="{{ route('owner.tenant.statement', $tenant->id) }}" class="cx-btn cx-btn--primary">
                                        <span class="iconify" data-icon="solar:document-text-linear"></span>{{ __('Statement') }}
                                    </a>
                                    <a href="{{ route('owner.tenant.details', [$tenant->id, 'tab' => 'profile']) }}" class="cx-btn cx-btn--ghost">
                                        <span class="iconify" data-icon="solar:user-circle-linear"></span>{{ __('Tenant profile') }}
                                    </a>
                                @else
                                    <a href="{{ route('owner.tenant.create') }}" class="cx-btn cx-btn--primary">
                                        <span class="iconify" data-icon="solar:user-plus-linear"></span>{{ __('Add a tenant') }}
                                    </a>
                                @endif
                                <a href="{{ route('owner.property.edit', $unit->property_id) }}" class="cx-btn cx-btn--ghost">
                                    <span class="iconify" data-icon="solar:pen-new-square-linear"></span>{{ __('Edit') }}
                                </a>
                            </div>
                        </header>

                        <section class="cx-prop-stats" aria-label="{{ __('Key figures') }}">
                            <div class="cx-stat">
                                <span class="cx-stat__label">{{ __('Monthly rent') }}</span>
                                <span class="cx-stat__value">{{ cxMoney($cxRent ?: 0) }}</span>
                            </div>
                            <div class="cx-stat">
                                <span class="cx-stat__label">{{ __('Collected') }}</span>
                                <span class="cx-stat__value">{{ cxMoney($stats['collected']) }}</span>
                                <span class="cx-stat__note">{{ trans_choice(':n paid invoice|:n paid invoices', $stats['paid_count'], ['n' => $stats['paid_count']]) }}</span>
                            </div>
                            <div class="cx-stat">
                                <span class="cx-stat__label">{{ __('Outstanding') }}</span>
                                <span class="cx-stat__value {{ $stats['outstanding'] > 0 ? 'cx-text-critical' : '' }}">{{ cxMoney($stats['outstanding']) }}</span>
                                <span class="cx-stat__note">{{ trans_choice(':n unpaid invoice|:n unpaid invoices', $stats['unpaid_count'], ['n' => $stats['unpaid_count']]) }}</span>
                            </div>
                            <div class="cx-stat">
                                <span class="cx-stat__label">{{ __('Last payment') }}</span>
                                <span class="cx-stat__value">{{ $stats['last_paid'] ? \Carbon\Carbon::parse($stats['last_paid'])->format('d M Y') : '—' }}</span>
                            </div>
                        </section>

                        <div class="cx-prop-grid">
                            <div class="cx-prop-main">
                                <section class="cx-panel">
                                    <div class="cx-panel__head">
                                        <h3 class="cx-panel__title">{{ __('Payment history') }}</h3>
                                        <span class="cx-muted small">{{ __('Last :n invoices', ['n' => count($chart)]) }}</span>
                                    </div>
                                    @if (count($chart))
                                        <div id="unitChart" class="cx-chart" role="img"
                                            aria-label="{{ __('Paid and unpaid amount for each invoice. The table below lists every invoice.') }}"></div>
                                    @else
                                        <div class="cx-empty"><span class="iconify" data-icon="solar:chart-2-bold-duotone"></span>
                                            <p>{{ __('No invoices for this unit yet.') }}</p></div>
                                    @endif
                                </section>

                                <section class="cx-panel">
                                    <div class="cx-panel__head">
                                        <h3 class="cx-panel__title">{{ __('Rent ledger') }} <span class="cx-count">{{ count($invoices) }}</span></h3>
                                        <div class="cx-seg" role="group" aria-label="{{ __('Filter invoices') }}" data-filter-target="#unitLedger">
                                            <button type="button" class="is-on" data-filter="all">{{ __('All') }}</button>
                                            <button type="button" data-filter="unpaid">{{ __('Unpaid') }}</button>
                                            <button type="button" data-filter="paid">{{ __('Paid') }}</button>
                                        </div>
                                    </div>
                                    <div class="cx-table-wrap">
                                        <table class="cx-table cx-table--nowrap" id="unitLedger">
                                            <thead>
                                                <tr>
                                                    <th>{{ __('Invoice') }}</th>
                                                    <th>{{ __('Period') }}</th>
                                                    @if (count($tenantNames) > 1)<th>{{ __('Tenant') }}</th>@endif
                                                    <th>{{ __('Due') }}</th>
                                                    <th class="text-end">{{ __('Amount') }}</th>
                                                    <th>{{ __('Status') }}</th>
                                                    <th class="text-end"><span class="visually-hidden">{{ __('Documents') }}</span></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @forelse ($invoices as $inv)
                                                    <tr data-state="{{ $inv->is_paid ? 'paid' : 'unpaid' }}">
                                                        <td class="fw-semibold">{{ $inv->invoice_no }}</td>
                                                        <td>{{ $inv->month }} {{ \Carbon\Carbon::parse($inv->created_at)->format('Y') }}</td>
                                                        @if (count($tenantNames) > 1)<td>{{ $tenantNames[$inv->tenant_id] ?? '—' }}</td>@endif
                                                        <td>{{ $inv->due_date ? \Carbon\Carbon::parse($inv->due_date)->format('d M Y') : '—' }}</td>
                                                        <td class="text-end cx-num">{{ cxMoney($inv->total) }}</td>
                                                        <td>
                                                            @if ($inv->is_paid)
                                                                <span class="cx-status cx-status--good"><span class="iconify" data-icon="solar:check-circle-linear"></span>{{ __('Paid') }} {{ \Carbon\Carbon::parse($inv->paid_at)->format('d M') }}</span>
                                                            @elseif ($inv->days_overdue > 0)
                                                                <span class="cx-status cx-status--critical"><span class="iconify" data-icon="solar:danger-circle-linear"></span>{{ trans_choice(':n day late|:n days late', $inv->days_overdue, ['n' => $inv->days_overdue]) }}</span>
                                                            @else
                                                                <span class="cx-status cx-status--warning"><span class="iconify" data-icon="solar:clock-circle-linear"></span>{{ __('Due') }}</span>
                                                            @endif
                                                        </td>
                                                        <td class="text-end text-nowrap">
                                                            <a class="cx-icon-btn" href="{{ route('owner.invoice.print', $inv->id) }}" target="_blank" title="{{ __('Invoice') }}" aria-label="{{ __('Open invoice :no', ['no' => $inv->invoice_no]) }}"><span class="iconify" data-icon="solar:document-text-linear"></span></a>
                                                            @if ($inv->is_paid)
                                                                <a class="cx-icon-btn" href="{{ route('owner.invoice.receipt', $inv->id) }}" target="_blank" title="{{ __('Receipt') }}" aria-label="{{ __('Open receipt for :no', ['no' => $inv->invoice_no]) }}"><span class="iconify" data-icon="solar:bill-check-linear"></span></a>
                                                                @if ($canManageBilling)
                                                                    <button type="button" class="cx-icon-btn" data-cx-unpay="{{ $inv->id }}" data-no="{{ $inv->invoice_no }}" title="{{ __('Undo payment') }}" aria-label="{{ __('Undo payment for :no', ['no' => $inv->invoice_no]) }}"><span class="iconify" data-icon="solar:undo-left-linear"></span></button>
                                                                @endif
                                                            @elseif ($canManageBilling)
                                                                <button type="button" class="cx-icon-btn cx-icon-btn--pay" data-cx-pay="{{ $inv->id }}" data-no="{{ $inv->invoice_no }}" data-total="{{ cxMoney($inv->total) }}" data-tenant="{{ $tenantNames[$inv->tenant_id] ?? '' }}" title="{{ __('Record payment') }}" aria-label="{{ __('Record payment for :no', ['no' => $inv->invoice_no]) }}"><span class="iconify" data-icon="solar:hand-money-linear"></span></button>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @empty
                                                    <tr><td colspan="7" class="text-center cx-muted py-4">{{ __('No invoices yet.') }}</td></tr>
                                                @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                </section>
                            </div>

                            <aside class="cx-prop-side">
                                <section class="cx-panel">
                                    <h3 class="cx-panel__title">{{ __('Current tenant') }}</h3>
                                    @if ($tenant)
                                        <a class="cx-person" href="{{ route('owner.tenant.details', [$tenant->id, 'tab' => 'profile']) }}">
                                            <span class="cx-avatar"><span class="cx-avatar__initials">{{ strtoupper(mb_substr($tenant->first_name, 0, 1) . mb_substr((string) $tenant->last_name, 0, 1)) }}</span></span>
                                            <span class="min-w-0">
                                                <strong>{{ $cxName }}</strong>
                                                <small>{{ $tenant->email }}</small>
                                            </span>
                                        </a>
                                        <dl class="cx-facts mt-3">
                                            @if ($tenant->contact_number)<div><dt>{{ __('Phone') }}</dt><dd>{{ $tenant->contact_number }}</dd></div>@endif
                                            <div><dt>{{ __('Lease start') }}</dt><dd>{{ $tenant->lease_start_date ? \Carbon\Carbon::parse($tenant->lease_start_date)->format('d M Y') : '—' }}</dd></div>
                                            <div><dt>{{ __('Lease end') }}</dt><dd>{{ $tenant->lease_end_date ? \Carbon\Carbon::parse($tenant->lease_end_date)->format('d M Y') : '—' }}</dd></div>
                                            <div><dt>{{ __('Rent due') }}</dt><dd>{{ __('Day :d of the month', ['d' => $tenant->due_date ?: 1]) }}</dd></div>
                                            <div><dt>{{ __('Deposit') }}</dt><dd>{{ cxMoney($tenant->security_deposit ?: 0) }}</dd></div>
                                        </dl>
                                        <div class="cx-btn-row mt-3">
                                            <a class="cx-btn cx-btn--ghost" href="{{ route('owner.tenant.details', [$tenant->id, 'tab' => 'payment']) }}">{{ __('Payments') }}</a>
                                            <a class="cx-btn cx-btn--ghost" href="{{ route('owner.tenant.statement', $tenant->id) }}">{{ __('Statement') }}</a>
                                        </div>
                                    @else
                                        <div class="cx-empty"><span class="iconify" data-icon="solar:home-smile-bold-duotone"></span>
                                            <p>{{ __('Nobody lives here right now.') }}</p></div>
                                    @endif
                                </section>

                                @if ($cxOverdue > 0)
                                    <section class="cx-panel">
                                        <h3 class="cx-panel__title">{{ __('How late is the money?') }}</h3>
                                        <ul class="cx-age-list">
                                            @foreach (['d30' => __('1–30 days'), 'd60' => __('31–60 days'), 'd90' => __('61–90 days'), 'd90plus' => __('Over 90 days')] as $k => $label)
                                                <li>
                                                    <span class="cx-age-list__label"><i class="cx-age-dot cx-age-dot--{{ $loop->iteration }}"></i>{{ $label }}</span>
                                                    <span class="cx-age-list__bar"><span class="cx-age-dot--{{ $loop->iteration }}" style="width: {{ $cxOverdue ? round($cxAge[$k] / $cxOverdue * 100, 1) : 0 }}%"></span></span>
                                                    <span class="cx-num">{{ cxMoney($cxAge[$k]) }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </section>
                                @endif

                                <section class="cx-panel">
                                    <h3 class="cx-panel__title">{{ __('Unit details') }}</h3>
                                    <dl class="cx-facts">
                                        <div><dt>{{ __('Bedrooms') }}</dt><dd>{{ $unit->bedroom ?: 0 }}</dd></div>
                                        <div><dt>{{ __('Bathrooms') }}</dt><dd>{{ $unit->bath ?: 0 }}</dd></div>
                                        <div><dt>{{ __('Kitchens') }}</dt><dd>{{ $unit->kitchen ?: 0 }}</dd></div>
                                        @if ($unit->square_feet)<div><dt>{{ __('Size') }}</dt><dd>{{ $unit->square_feet }}</dd></div>@endif
                                        @if ($unit->parking)<div><dt>{{ __('Parking') }}</dt><dd>{{ $unit->parking }}</dd></div>@endif
                                        @if ($unit->condition)<div><dt>{{ __('Condition') }}</dt><dd>{{ $unit->condition }}</dd></div>@endif
                                        @if ($unit->amenities)<div><dt>{{ __('Amenities') }}</dt><dd>{{ $unit->amenities }}</dd></div>@endif
                                    </dl>
                                </section>

                                @if (count($pastTenants))
                                    <section class="cx-panel">
                                        <h3 class="cx-panel__title">{{ __('Previous tenants') }}</h3>
                                        <ul class="cx-plain-list">
                                            @foreach ($pastTenants as $pt)
                                                <li><a class="cx-link" href="{{ route('owner.tenant.statement', $pt->id) }}">{{ trim($pt->first_name . ' ' . $pt->last_name) }}</a>
                                                    <span class="cx-muted small">{{ $pt->close_date ? __('left :d', ['d' => \Carbon\Carbon::parse($pt->close_date)->format('M Y')]) : '' }}</span></li>
                                            @endforeach
                                        </ul>
                                    </section>
                                @endif
                            </aside>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @if ($canManageBilling)
        @include('owner.partials.invoice-payment')
    @endif
@endsection

@push('script')
    <script src="{{ asset('assets/libs/apexcharts/apexcharts.min.js') }}"></script>
    <script>
        window.CX_CHART_CFG = { symbol: @json(getCurrencySymbol()), placement: @json(getCurrencyPlacement()) };
    </script>
    <script src="{{ asset('assets/js/calyx-charts.js') }}?v=1"></script>
    <script>
        (function () {
            var rows = @json($chart);
            if (rows.length && window.CxCharts) {
                CxCharts.make('#unitChart', function (p) {
                    return {
                        chart: { type: 'bar', height: 280, stacked: true },
                        colors: [p.series[0], p.series[1]],
                        series: [
                            { name: @json(__('Paid')), data: rows.map(function (r) { return r.paid; }) },
                            { name: @json(__('Unpaid')), data: rows.map(function (r) { return r.unpaid; }) }
                        ],
                        xaxis: { categories: rows.map(function (r) { return r.label; }), tickAmount: 8 },
                        plotOptions: { bar: { columnWidth: '62%', borderRadius: 4, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last' } },
                        stroke: { show: true, width: 2, colors: [p.surface] },
                        tooltip: {
                            shared: true, intersect: false,
                            x: { formatter: function (v, o) { var r = rows[o.dataPointIndex]; return r ? r.label + ' · ' + r.no : v; } },
                            y: { formatter: function (v) { return CxCharts.money(v); } }
                        }
                    };
                });
            }
            document.querySelectorAll('.cx-seg[data-filter-target]').forEach(function (seg) {
                var table = document.querySelector(seg.getAttribute('data-filter-target'));
                seg.addEventListener('click', function (e) {
                    var b = e.target.closest('button[data-filter]');
                    if (!b || !table) return;
                    seg.querySelectorAll('button').forEach(function (x) { x.classList.toggle('is-on', x === b); x.setAttribute('aria-pressed', x === b); });
                    var f = b.getAttribute('data-filter');
                    table.querySelectorAll('tbody tr[data-state]').forEach(function (tr) {
                        tr.hidden = f !== 'all' && tr.getAttribute('data-state') !== f;
                    });
                });
            });
        })();
    </script>
@endpush
