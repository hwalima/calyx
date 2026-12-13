@extends('owner.layouts.app')

@section('content')
    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">
                <div class="page-content-wrapper bg-white p-30 radius-20">
                    <div class="row">
                        <div class="col-12">
                            <div class="page-title-box d-sm-flex align-items-center justify-content-between border-bottom mb-20">
                                <div class="page-title-left">
                                    <h3 class="mb-sm-0">{{ __('Leases') }}</h3>
                                </div>
                                <div class="page-title-right">
                                    <ol class="breadcrumb mb-0">
                                        <li class="breadcrumb-item"><a href="{{ route('owner.dashboard') }}">{{ __('Dashboard') }}</a></li>
                                        <li class="breadcrumb-item"><a href="{{ route('owner.tenant.index') }}">{{ __('Tenants') }}</a></li>
                                        <li class="breadcrumb-item active" aria-current="page">{{ __('Leases') }}</li>
                                    </ol>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="cx-arrears">
                        <section class="cx-prop-stats" aria-label="{{ __('Key figures') }}">
                            <div class="cx-stat">
                                <span class="cx-stat__label">{{ __('Lease already ended') }}</span>
                                <span class="cx-stat__value {{ $counts['expired'] ? 'cx-text-critical' : '' }}">{{ $counts['expired'] }}</span>
                                <span class="cx-stat__note">{{ __('Still billed at the old rent') }}</span>
                            </div>
                            <div class="cx-stat">
                                <span class="cx-stat__label">{{ __('Ending in 30 days') }}</span>
                                <span class="cx-stat__value">{{ $counts['soon'] }}</span>
                            </div>
                            <div class="cx-stat">
                                <span class="cx-stat__label">{{ __('Moving out') }}</span>
                                <span class="cx-stat__value">{{ $counts['moving'] }}</span>
                            </div>
                        </section>

                        <section class="cx-panel">
                            <div class="cx-panel__head">
                                <h3 class="cx-panel__title">{{ __('Leases to look at') }} <span class="cx-count">{{ $rows->count() }}</span></h3>
                                <div class="cx-seg" role="group" aria-label="{{ __('Show leases ending within') }}">
                                    @foreach (['30' => __('30 days'), '90' => __('90 days'), 'all' => __('All leases')] as $k => $label)
                                        <a href="{{ route('owner.leases.index', ['range' => $k]) }}" class="cx-seg__link {{ $range === $k ? 'is-on' : '' }}" @if ($range === $k) aria-current="true" @endif>{{ $label }}</a>
                                    @endforeach
                                </div>
                            </div>
                            @if ($rows->isEmpty())
                                <div class="cx-empty"><span class="iconify" data-icon="solar:calendar-mark-bold-duotone"></span>
                                    <p>{{ __('No leases end in this period.') }}</p></div>
                            @else
                                <div class="cx-table-wrap">
                                    <table class="cx-table cx-table--nowrap">
                                        <thead>
                                            <tr>
                                                <th>{{ __('Tenant') }}</th>
                                                <th>{{ __('Unit') }}</th>
                                                <th class="text-end">{{ __('Rent') }}</th>
                                                <th>{{ __('Lease ends') }}</th>
                                                <th>{{ __('Status') }}</th>
                                                <th class="text-end"><span class="visually-hidden">{{ __('Actions') }}</span></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($rows as $t)
                                                <tr>
                                                    <td><a class="fw-semibold" href="{{ route('owner.tenant.details', [$t->id, 'tab' => 'profile']) }}">{{ $t->name }}</a></td>
                                                    <td>
                                                        @if ($t->unit_id)
                                                            <a href="{{ route('owner.property.unit.show', $t->unit_id) }}">{{ $t->property_name }} · {{ $t->unit_name }}</a>
                                                        @else
                                                            {{ $t->property_name }}
                                                        @endif
                                                    </td>
                                                    <td class="text-end cx-num">
                                                        {{ cxMoney($t->rent) }}
                                                        @if ($t->next_rent !== null)
                                                            <br><small class="cx-muted">{{ __(':rent from :month', ['rent' => cxMoney($t->next_rent), 'month' => \Carbon\Carbon::parse($t->next_rent_from)->format('M Y')]) }}</small>
                                                        @endif
                                                    </td>
                                                    <td>{{ $t->lease_end_date ? \Carbon\Carbon::parse($t->lease_end_date)->format('d M Y') : '—' }}</td>
                                                    <td>
                                                        @if ($t->state === 'moving_out')
                                                            <span class="cx-status cx-status--warning"><span class="iconify" data-icon="solar:logout-2-linear"></span>{{ __('Moving out :date', ['date' => \Carbon\Carbon::parse($t->move_out_date)->format('d M Y')]) }}</span>
                                                        @elseif ($t->state === 'expired')
                                                            <span class="cx-status cx-status--critical"><span class="iconify" data-icon="solar:danger-circle-linear"></span>{{ trans_choice('Ended :n day ago|Ended :n days ago', abs($t->days_left), ['n' => abs($t->days_left)]) }}</span>
                                                        @elseif ($t->state === 'soon')
                                                            <span class="cx-status cx-status--warning"><span class="iconify" data-icon="solar:clock-circle-linear"></span>{{ $t->days_left === 0 ? __('Ends today') : trans_choice('Ends in :n day|Ends in :n days', $t->days_left, ['n' => $t->days_left]) }}</span>
                                                        @elseif ($t->state === 'no_end')
                                                            <span class="cx-status"><span class="iconify" data-icon="solar:infinity-linear"></span>{{ __('No end date') }}</span>
                                                        @else
                                                            <span class="cx-status cx-status--good"><span class="iconify" data-icon="solar:calendar-linear"></span>{{ trans_choice('Ends in :n day|Ends in :n days', $t->days_left, ['n' => $t->days_left]) }}</span>
                                                        @endif
                                                    </td>
                                                    <td class="text-end">
                                                        <div class="d-inline-flex gap-1">
                                                            <button type="button" class="cx-btn cx-btn--primary cx-btn--sm" data-renew="{{ $t->id }}"
                                                                data-name="{{ $t->name }}" data-end="{{ $t->lease_end_date }}" data-rent="{{ $t->rent }}">{{ __('Renew') }}</button>
                                                            @if ($t->state === 'moving_out')
                                                                <button type="button" class="cx-btn cx-btn--ghost cx-btn--sm" data-moveout-cancel="{{ $t->id }}" data-name="{{ $t->name }}">{{ __('Cancel move-out') }}</button>
                                                            @else
                                                                <button type="button" class="cx-btn cx-btn--ghost cx-btn--sm" data-moveout="{{ $t->id }}" data-name="{{ $t->name }}" data-end="{{ $t->lease_end_date }}">{{ __('Moving out') }}</button>
                                                            @endif
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </section>

                        @if ($history->isNotEmpty())
                            <section class="cx-panel">
                                <h3 class="cx-panel__title">{{ __('Recent renewals') }}</h3>
                                <ul class="cx-plain-list">
                                    @foreach ($history as $h)
                                        <li>
                                            <span><strong>{{ trim($h->first_name . ' ' . $h->last_name) }}</strong>
                                                <span class="cx-muted">{{ __('to :date', ['date' => \Carbon\Carbon::parse($h->new_end_date)->format('d M Y')]) }}</span></span>
                                            <span class="cx-muted">
                                                @if ((float) $h->new_rent !== (float) $h->old_rent)
                                                    {{ cxMoney($h->old_rent) }} → {{ cxMoney($h->new_rent) }}{{ $h->new_rent_from ? ' ' . __('from :month', ['month' => \Carbon\Carbon::parse($h->new_rent_from)->format('M Y')]) : '' }}
                                                @else
                                                    {{ __('Same rent') }}
                                                @endif
                                                · {{ \Carbon\Carbon::parse($h->created_at)->format('d M Y') }}
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                            </section>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Renew --}}
    <div class="modal fade" id="cxRenewModal" tabindex="-1" aria-labelledby="cxRenewTitle" aria-hidden="true" data-url="{{ route('owner.leases.renew', '@') }}">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content cx-pay-modal" id="cxRenewForm" novalidate>
                <div class="modal-header">
                    <div>
                        <h4 class="modal-title" id="cxRenewTitle">{{ __('Renew lease') }}</h4>
                        <p class="cx-panel__sub mb-0" data-renew-name></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"><span class="iconify" data-icon="solar:close-circle-linear"></span></button>
                </div>
                <div class="modal-body">
                    <p class="cx-muted small mb-3" data-renew-current></p>
                    <label class="label-text-title color-heading font-medium mb-2">{{ __('Renew for') }}</label>
                    <div class="cx-seg mb-2" role="group" data-renew-term>
                        <button type="button" data-months="6">{{ __('6 months') }}</button>
                        <button type="button" data-months="12" class="is-on">{{ __('12 months') }}</button>
                        <button type="button" data-months="24">{{ __('24 months') }}</button>
                    </div>
                    <div class="mb-3">
                        <label class="label-text-title color-heading font-medium mb-2" for="cxRenewEnd">{{ __('New end date') }}</label>
                        <input type="date" class="form-control" id="cxRenewEnd" name="new_end_date" required>
                    </div>
                    <label class="label-text-title color-heading font-medium mb-2" for="cxRenewPct">{{ __('Rent') }}</label>
                    <div class="d-flex gap-2 align-items-center mb-2">
                        <div class="input-group" style="max-width: 150px;">
                            <input type="number" class="form-control" id="cxRenewPct" step="0.1" min="0" max="100" value="0" aria-label="{{ __('Increase in percent') }}">
                            <span class="input-group-text">%</span>
                        </div>
                        <span class="cx-muted">{{ __('or') }}</span>
                        <input type="number" class="form-control" id="cxRenewRent" name="new_rent" step="0.01" min="0.01" aria-label="{{ __('New monthly rent') }}">
                    </div>
                    <p class="small cx-muted mb-0" data-renew-note></p>
                    <p class="text-danger small mt-2 mb-0" data-renew-error role="alert" hidden></p>
                </div>
                <div class="modal-footer justify-content-end gap-2">
                    <button type="button" class="cx-btn cx-btn--ghost" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="cx-btn cx-btn--primary">{{ __('Renew lease') }}</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Moving out --}}
    <div class="modal fade" id="cxMoveModal" tabindex="-1" aria-labelledby="cxMoveTitle" aria-hidden="true" data-url="{{ route('owner.leases.move-out', '@') }}">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content cx-pay-modal" id="cxMoveForm" novalidate>
                <div class="modal-header">
                    <div>
                        <h4 class="modal-title" id="cxMoveTitle">{{ __('Moving out') }}</h4>
                        <p class="cx-panel__sub mb-0" data-move-name></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"><span class="iconify" data-icon="solar:close-circle-linear"></span></button>
                </div>
                <div class="modal-body">
                    <label class="label-text-title color-heading font-medium mb-2" for="cxMoveDate">{{ __('Move-out date') }}</label>
                    <input type="date" class="form-control" id="cxMoveDate" name="move_out_date" required>
                    <p class="small cx-muted mt-2 mb-0">{{ __('Rent is billed for the month they leave in, then stops. When they have left, close the tenancy from their profile to record the deposit refund.') }}</p>
                    <p class="text-danger small mt-2 mb-0" data-move-error role="alert" hidden></p>
                </div>
                <div class="modal-footer justify-content-end gap-2">
                    <button type="button" class="cx-btn cx-btn--ghost" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="cx-btn cx-btn--primary">{{ __('Save') }}</button>
                </div>
            </form>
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
        current: @json(__('Current lease ends :end. Rent :rent.')),
        noEnd: @json(__('This lease has no end date. Rent :rent.')),
        same: @json(__('Rent stays the same.')),
        change: @json(__('New rent :rent. It starts the month after the current lease ends, never on a month already billed.')),
        cancelTitle: @json(__('Cancel the move-out?')),
        cancelText: @json(__(':name will stay and keep being billed.')),
        yes: @json(__('Yes, cancel it')),
        no: @json(__('Keep it'))
    };
    var fmt = new Intl.NumberFormat(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    var money = { format: function (v) { return @json(getCurrencySymbol()) + ' ' + fmt.format(v); } };

    function post(url, body) {
        return fetch(url, { method: 'POST', body: body, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.status !== false, j: j }; }); });
    }
    function firstError(j) {
        if (j && j.errors) { var k = Object.keys(j.errors)[0]; if (k) return j.errors[k][0]; }
        return (j && j.message) || t.failed;
    }
    function done(res) {
        if (window.toastr) toastr.success(res.j.message);
        setTimeout(function () { location.reload(); }, 700);
    }
    function iso(d) { var x = new Date(d); x.setMinutes(x.getMinutes() - x.getTimezoneOffset()); return x.toISOString().slice(0, 10); }
    // Add months to a lease end; a lease that ends on a month's last day keeps ending on a last day.
    function addMonths(dateStr, m) {
        var d = dateStr ? new Date(dateStr + 'T00:00:00') : new Date();
        var lastDay = new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate() === d.getDate();
        var r = new Date(d.getFullYear(), d.getMonth() + m, 1);
        var dim = new Date(r.getFullYear(), r.getMonth() + 1, 0).getDate();
        r.setDate(lastDay ? dim : Math.min(d.getDate(), dim));
        return iso(r);
    }

    // Renew
    var rm = document.getElementById('cxRenewModal'), rf = document.getElementById('cxRenewForm');
    var end = document.getElementById('cxRenewEnd'), pct = document.getElementById('cxRenewPct'), rent = document.getElementById('cxRenewRent');
    var cur = null;
    function note() {
        var v = parseFloat(rent.value);
        rf.querySelector('[data-renew-note]').textContent = (!v || Math.abs(v - cur.rent) < 0.005) ? t.same : t.change.replace(':rent', money.format(v));
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-renew]');
        if (!b) return;
        cur = { id: b.dataset.renew, end: b.dataset.end, rent: parseFloat(b.dataset.rent) || 0 };
        rf.reset();
        rf.querySelector('[data-renew-error]').hidden = true;
        rm.querySelector('[data-renew-name]').textContent = b.dataset.name;
        rm.querySelector('[data-renew-current]').textContent = (cur.end ? t.current.replace(':end', new Date(cur.end + 'T00:00:00').toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: 'numeric' })) : t.noEnd).replace(':rent', money.format(cur.rent));
        rf.querySelectorAll('[data-renew-term] button').forEach(function (x) { x.classList.toggle('is-on', x.dataset.months === '12'); });
        end.value = addMonths(cur.end, 12);
        pct.value = 0; rent.value = cur.rent.toFixed(2);
        note();
        bootstrap.Modal.getOrCreateInstance(rm).show();
    });
    rf.querySelector('[data-renew-term]').addEventListener('click', function (e) {
        var x = e.target.closest('button'); if (!x) return;
        rf.querySelectorAll('[data-renew-term] button').forEach(function (y) { y.classList.toggle('is-on', y === x); });
        end.value = addMonths(cur.end, parseInt(x.dataset.months, 10));
    });
    end.addEventListener('input', function () { rf.querySelectorAll('[data-renew-term] button').forEach(function (y) { y.classList.remove('is-on'); }); });
    pct.addEventListener('input', function () { rent.value = (cur.rent * (1 + (parseFloat(pct.value) || 0) / 100)).toFixed(2); note(); });
    rent.addEventListener('input', function () { var v = parseFloat(rent.value) || 0; pct.value = cur.rent ? ((v / cur.rent - 1) * 100).toFixed(1) : 0; note(); });
    rf.addEventListener('submit', function (e) {
        e.preventDefault();
        var btn = rf.querySelector('[type=submit]'), err = rf.querySelector('[data-renew-error]');
        btn.disabled = true; err.hidden = true;
        var body = new FormData(); body.append('new_end_date', end.value);
        if (rent.value && Math.abs(parseFloat(rent.value) - cur.rent) >= 0.005) body.append('new_rent', rent.value);
        post(rm.dataset.url.replace('@', cur.id), body).then(function (res) {
            btn.disabled = false;
            if (!res.ok) { err.textContent = firstError(res.j); err.hidden = false; return; }
            bootstrap.Modal.getOrCreateInstance(rm).hide(); done(res);
        }).catch(function () { btn.disabled = false; err.textContent = t.failed; err.hidden = false; });
    });

    // Moving out
    var mm = document.getElementById('cxMoveModal'), mf = document.getElementById('cxMoveForm'), mid = null;
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-moveout]');
        if (b) {
            mid = b.dataset.moveout; mf.reset();
            mf.querySelector('[data-move-error]').hidden = true;
            mm.querySelector('[data-move-name]').textContent = b.dataset.name;
            mf.move_out_date.value = b.dataset.end || iso(new Date());
            bootstrap.Modal.getOrCreateInstance(mm).show();
            return;
        }
        var c = e.target.closest('[data-moveout-cancel]');
        if (c) {
            var go = function () {
                var body = new FormData(); body.append('cancel', 1);
                post(mm.dataset.url.replace('@', c.dataset.moveoutCancel), body).then(function (res) {
                    if (!res.ok) { if (window.toastr) toastr.error(firstError(res.j)); return; }
                    done(res);
                });
            };
            var text = t.cancelText.replace(':name', c.dataset.name);
            if (window.Swal) {
                Swal.fire({ title: t.cancelTitle, text: text, icon: 'question', showCancelButton: true, confirmButtonText: t.yes, cancelButtonText: t.no })
                    .then(function (r) { if (r.isConfirmed || r.value) go(); });
            } else if (confirm(t.cancelTitle + '\n\n' + text)) { go(); }
        }
    });
    mf.addEventListener('submit', function (e) {
        e.preventDefault();
        var btn = mf.querySelector('[type=submit]'), err = mf.querySelector('[data-move-error]');
        btn.disabled = true; err.hidden = true;
        post(mm.dataset.url.replace('@', mid), new FormData(mf)).then(function (res) {
            btn.disabled = false;
            if (!res.ok) { err.textContent = firstError(res.j); err.hidden = false; return; }
            bootstrap.Modal.getOrCreateInstance(mm).hide(); done(res);
        }).catch(function () { btn.disabled = false; err.textContent = t.failed; err.hidden = false; });
    });
})();
</script>
@endpush
