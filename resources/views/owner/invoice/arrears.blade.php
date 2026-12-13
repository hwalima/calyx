@extends('owner.layouts.app')

@section('content')
    @php
        $cxAgeLabels = ['d30' => __('1–30 days'), 'd60' => __('31–60 days'), 'd90' => __('61–90 days'), 'd90plus' => __('Over 90 days')];
        $cxTotal = $summary['total'];
        $cxAwaiting = $summary['tenants']->sum('awaiting');
    @endphp
    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">
                <div class="page-content-wrapper bg-white p-30 radius-20">
                    <div class="row">
                        <div class="col-12">
                            <div class="page-title-box d-sm-flex align-items-center justify-content-between border-bottom mb-20">
                                <div class="page-title-left">
                                    <h3 class="mb-sm-0">{{ __('Arrears') }}</h3>
                                </div>
                                <div class="page-title-right">
                                    <ol class="breadcrumb mb-0">
                                        <li class="breadcrumb-item"><a href="{{ route('owner.dashboard') }}">{{ __('Dashboard') }}</a></li>
                                        <li class="breadcrumb-item"><a href="{{ route('owner.invoice.index') }}">{{ __('Billing Center') }}</a></li>
                                        <li class="breadcrumb-item active" aria-current="page">{{ __('Arrears') }}</li>
                                    </ol>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="cx-arrears">
                        <div class="cx-arrears__bar">
                            <form method="get" class="cx-arrears__filter">
                                <label class="visually-hidden" for="cxArrProperty">{{ __('Property') }}</label>
                                <select class="form-select" id="cxArrProperty" name="property" onchange="this.form.submit()">
                                    <option value="">{{ __('All properties') }}</option>
                                    @foreach ($properties as $p)
                                        <option value="{{ $p->id }}" @selected($propertyId === $p->id)>{{ $p->name }}</option>
                                    @endforeach
                                </select>
                            </form>
                            <div class="form-check form-switch cx-switch mb-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="cxArrWeekly"
                                    data-url="{{ route('owner.arrears.weekly') }}" @checked($weeklyOn) @disabled(!$emailOn && !$weeklyOn)>
                                <label class="form-check-label color-heading font-medium" for="cxArrWeekly">{{ __('Email tenants in arrears every Monday') }}</label>
                            </div>
                        </div>
                        @if (!$emailOn)
                            <p class="cx-arrears__note"><span class="iconify" data-icon="solar:info-circle-linear"></span>{{ __('Email is switched off or not set up, so arrears emails cannot be sent yet. Turn on "Send email" in the admin email settings.') }}</p>
                        @endif

                        <section class="cx-prop-stats" aria-label="{{ __('Key figures') }}">
                            <div class="cx-stat">
                                <span class="cx-stat__label">{{ __('Total overdue') }}</span>
                                <span class="cx-stat__value {{ $cxTotal > 0 ? 'cx-text-critical' : '' }}">{{ cxMoney($cxTotal) }}</span>
                                <span class="cx-stat__note">{{ trans_choice(':n invoice|:n invoices', $summary['invoice_count'], ['n' => $summary['invoice_count']]) }}</span>
                            </div>
                            <div class="cx-stat">
                                <span class="cx-stat__label">{{ __('Tenants behind') }}</span>
                                <span class="cx-stat__value">{{ $summary['tenant_count'] }}</span>
                            </div>
                            <div class="cx-stat">
                                <span class="cx-stat__label">{{ __('Over 90 days late') }}</span>
                                <span class="cx-stat__value">{{ cxMoney($summary['buckets']['d90plus']) }}</span>
                                <span class="cx-stat__note">{{ $cxTotal ? round($summary['buckets']['d90plus'] / $cxTotal * 100) : 0 }}% {{ __('of the total') }}</span>
                            </div>
                            <div class="cx-stat">
                                <span class="cx-stat__label">{{ __('Waiting for you to confirm') }}</span>
                                <span class="cx-stat__value">{{ $cxAwaiting }}</span>
                                <span class="cx-stat__note"><a href="{{ route('owner.invoice.index') }}">{{ __('Payment requests') }}</a></span>
                            </div>
                        </section>

                        @if ($summary['tenant_count'] === 0)
                            <section class="cx-panel">
                                <div class="cx-empty"><span class="iconify" data-icon="solar:verified-check-bold-duotone"></span>
                                    <p>{{ __('Nobody is behind on rent. Nice.') }}</p></div>
                            </section>
                        @else
                            <section class="cx-panel">
                                <h3 class="cx-panel__title">{{ __('How late is the money?') }}</h3>
                                <ul class="cx-age-list">
                                    @foreach ($cxAgeLabels as $k => $label)
                                        <li>
                                            <span class="cx-age-list__label"><i class="cx-age-dot cx-age-dot--{{ $loop->iteration }}"></i>{{ $label }}</span>
                                            <span class="cx-age-list__bar"><span class="cx-age-dot--{{ $loop->iteration }}" style="width: {{ $cxTotal ? round($summary['buckets'][$k] / $cxTotal * 100, 1) : 0 }}%"></span></span>
                                            <span class="cx-num">{{ cxMoney($summary['buckets'][$k]) }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </section>

                            <section class="cx-panel">
                                <div class="cx-panel__head">
                                    <h3 class="cx-panel__title">{{ __('Who owes what') }} <span class="cx-count">{{ $summary['tenant_count'] }}</span></h3>
                                    <div class="cx-arrears__tools">
                                        <label class="visually-hidden" for="cxArrSearch">{{ __('Search tenants') }}</label>
                                        <input type="search" class="form-control form-control-sm" id="cxArrSearch" placeholder="{{ __('Search tenant or unit') }}">
                                        <div class="cx-seg" role="group" aria-label="{{ __('Filter tenants') }}" data-arr-filter>
                                            <button type="button" class="is-on" data-filter="all">{{ __('All') }}</button>
                                            <button type="button" data-filter="current">{{ __('Current tenants') }}</button>
                                            <button type="button" data-filter="former">{{ __('Former') }}</button>
                                        </div>
                                    </div>
                                </div>
                                <div class="cx-table-wrap">
                                    <table class="cx-table cx-table--nowrap" id="cxArrTable">
                                        <thead>
                                            <tr>
                                                <th>{{ __('Tenant') }}</th>
                                                <th>{{ __('Unit') }}</th>
                                                @foreach ($cxAgeLabels as $label)<th class="text-end">{{ $label }}</th>@endforeach
                                                <th class="text-end">{{ __('Total') }}</th>
                                                <th>{{ __('Oldest') }}</th>
                                                <th class="text-end"><span class="visually-hidden">{{ __('Actions') }}</span></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($summary['tenants'] as $t)
                                                <tr data-state="{{ $t['active'] ? 'current' : 'former' }}" data-search="{{ strtolower($t['name'] . ' ' . $t['property'] . ' ' . $t['unit']) }}">
                                                    <td>
                                                        <a class="fw-semibold" href="{{ route('owner.tenant.details', [$t['tenant_id'], 'tab' => 'profile']) }}">{{ $t['name'] }}</a>
                                                        @if (!$t['active'])<span class="cx-count ms-1">{{ __('Former') }}</span>@endif
                                                        @if ($t['awaiting'])
                                                            <br><small class="cx-muted"><span class="iconify" data-icon="solar:hourglass-line-linear"></span> {{ trans_choice(':n payment to confirm|:n payments to confirm', $t['awaiting'], ['n' => $t['awaiting']]) }}</small>
                                                        @endif
                                                    </td>
                                                    <td>
                                                        @if ($t['unit_id'])
                                                            <a href="{{ route('owner.property.unit.show', $t['unit_id']) }}">{{ $t['property'] }} · {{ $t['unit'] }}</a>
                                                        @else
                                                            {{ $t['property'] }}
                                                        @endif
                                                    </td>
                                                    @foreach ($cxAgeLabels as $k => $label)
                                                        <td class="text-end cx-num {{ $t[$k] > 0 ? '' : 'cx-muted' }}">{{ $t[$k] > 0 ? cxMoney($t[$k]) : '—' }}</td>
                                                    @endforeach
                                                    <td class="text-end cx-num fw-semibold">{{ cxMoney($t['total']) }}</td>
                                                    <td>{{ trans_choice(':n day|:n days', $t['oldest_days'], ['n' => $t['oldest_days']]) }}</td>
                                                    <td class="text-end">
                                                        <div class="d-inline-flex gap-1">
                                                            <a href="{{ route('owner.tenant.statement', $t['tenant_id']) }}" target="_blank" class="cx-icon-btn" title="{{ __('Statement') }}" aria-label="{{ __('Statement for :name', ['name' => $t['name']]) }}"><span class="iconify" data-icon="solar:document-text-linear"></span></a>
                                                            <button type="button" class="cx-icon-btn" data-arr-email="{{ route('owner.arrears.email', $t['tenant_id']) }}" data-name="{{ $t['name'] }}"
                                                                @disabled(!$emailOn || !$t['email']) title="{{ $t['email'] ? __('Email statement to :email', ['email' => $t['email']]) : __('No email address') }}" aria-label="{{ __('Email statement to :name', ['name' => $t['name']]) }}"><span class="iconify" data-icon="solar:letter-linear"></span></button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                        <tfoot>
                                            <tr>
                                                <th colspan="2">{{ __('Total') }}</th>
                                                @foreach ($cxAgeLabels as $k => $label)<th class="text-end cx-num">{{ cxMoney($summary['buckets'][$k]) }}</th>@endforeach
                                                <th class="text-end cx-num">{{ cxMoney($cxTotal) }}</th>
                                                <th colspan="2"></th>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                                <p class="cx-muted small mt-2 mb-0" data-arr-none hidden>{{ __('No tenants match.') }}</p>
                            </section>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script')
<script>
(function () {
    'use strict';
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;
    var t = {
        failed: @json(__('Something went wrong. Please try again.')),
        confirmTitle: @json(__('Email statement?')),
        confirmText: @json(__(':name will be emailed a list of their overdue invoices and the total.')),
        send: @json(__('Send')),
        cancel: @json(__('Cancel'))
    };
    function post(url, body) {
        return fetch(url, { method: 'POST', body: body, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.status !== false, j: j }; }); });
    }
    function notify(ok, msg) {
        if (window.toastr) { ok ? toastr.success(msg) : toastr.error(msg); } else { alert(msg); }
    }

    // Filters: search box + current/former
    var table = document.getElementById('cxArrTable');
    if (table) {
        var search = document.getElementById('cxArrSearch'), seg = document.querySelector('[data-arr-filter]'), state = 'all';
        var none = document.querySelector('[data-arr-none]');
        var apply = function () {
            var q = (search.value || '').trim().toLowerCase(), shown = 0;
            table.querySelectorAll('tbody tr').forEach(function (tr) {
                var ok = (state === 'all' || tr.dataset.state === state) && (!q || tr.dataset.search.indexOf(q) !== -1);
                tr.hidden = !ok; if (ok) shown++;
            });
            none.hidden = shown > 0;
        };
        search.addEventListener('input', apply);
        seg.addEventListener('click', function (e) {
            var b = e.target.closest('button'); if (!b) return;
            seg.querySelectorAll('button').forEach(function (x) { x.classList.toggle('is-on', x === b); });
            state = b.dataset.filter; apply();
        });
    }

    // Email one tenant
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-arr-email]');
        if (!btn) return;
        var go = function () {
            btn.disabled = true;
            post(btn.dataset.arrEmail).then(function (res) {
                btn.disabled = false;
                notify(res.ok, res.j.message || t.failed);
            }).catch(function () { btn.disabled = false; notify(false, t.failed); });
        };
        var text = t.confirmText.replace(':name', btn.dataset.name);
        if (window.Swal) {
            Swal.fire({ title: t.confirmTitle, text: text, icon: 'question', showCancelButton: true, confirmButtonText: t.send, cancelButtonText: t.cancel })
                .then(function (r) { if (r.isConfirmed || r.value) go(); });
        } else if (confirm(t.confirmTitle + '\n\n' + text)) { go(); }
    });

    // Weekly switch
    var weekly = document.getElementById('cxArrWeekly');
    if (weekly) {
        weekly.addEventListener('change', function () {
            var body = new FormData(); body.append('on', weekly.checked ? 1 : 0);
            weekly.disabled = true;
            post(weekly.dataset.url, body).then(function (res) {
                weekly.disabled = false;
                if (!res.ok) weekly.checked = !weekly.checked;
                notify(res.ok, res.j.message || t.failed);
            }).catch(function () { weekly.disabled = false; weekly.checked = !weekly.checked; notify(false, t.failed); });
        });
    }
})();
</script>
@endpush
