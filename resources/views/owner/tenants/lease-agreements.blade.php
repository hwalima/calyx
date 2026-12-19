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
                                    <h3 class="mb-sm-0">{{ __('Lease agreements') }}</h3>
                                </div>
                                <div class="page-title-right">
                                    <ol class="breadcrumb mb-0">
                                        <li class="breadcrumb-item"><a href="{{ route('owner.dashboard') }}">{{ __('Dashboard') }}</a></li>
                                        <li class="breadcrumb-item"><a href="{{ route('owner.tenant.index') }}">{{ __('Tenants') }}</a></li>
                                        <li class="breadcrumb-item active" aria-current="page">{{ __('Lease agreements') }}</li>
                                    </ol>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="cx-arrears" id="cxLeaseDocs" data-terms-url="{{ route('owner.lease-agreement.terms', '@') }}"
                         data-store-url="{{ route('owner.lease-agreement.store', '@') }}" data-withdraw-url="{{ route('owner.lease-agreement.withdraw', '@') }}">

                        <section class="cx-panel">
                            <div class="cx-panel__head">
                                <div>
                                    <h3 class="cx-panel__title">{{ __('Issue :year leases to all tenants', ['year' => $year]) }}</h3>
                                    <p class="cx-panel__sub mb-0">
                                        {{ __('Each tenant gets a lease with their name, unit, rent, deposit and due date filled in. They can view and download it under Documents.') }}
                                    </p>
                                </div>
                            </div>
                            <form class="d-flex flex-wrap align-items-end gap-3" id="cxIssueAll" action="{{ route('owner.lease-agreement.issue-all') }}" novalidate>
                                <div>
                                    <label class="label-text-title color-heading font-medium mb-2" for="cxAllStart">{{ __('Lease starts') }}</label>
                                    <input type="date" class="form-control" id="cxAllStart" name="start_date" value="{{ $start->toDateString() }}" required>
                                </div>
                                <div>
                                    <label class="label-text-title color-heading font-medium mb-2" for="cxAllEnd">{{ __('Lease ends') }}</label>
                                    <input type="date" class="form-control" id="cxAllEnd" name="end_date" value="{{ $end->toDateString() }}" required>
                                </div>
                                <button type="submit" class="cx-btn cx-btn--primary">
                                    <span class="iconify" data-icon="solar:document-add-linear"></span>{{ __('Issue leases') }}
                                </button>
                                <p class="small cx-muted mb-0 w-100">
                                    {{ __(':n of :total active tenants already have a lease starting :date. Tenants who already have one are left as they are. No deposit is charged; to charge one, edit that tenant\'s lease and tick "Charge a deposit".', ['n' => $issuedForStart, 'total' => $activeCount, 'date' => $start->format('d M Y')]) }}
                                </p>
                            </form>
                        </section>

                        <section class="cx-panel">
                            <div class="cx-panel__head">
                                <h3 class="cx-panel__title">{{ __(':year leases', ['year' => $year]) }} <span class="cx-count">{{ $rows->whereNotNull('agreement_id')->count() }}/{{ $rows->count() }}</span></h3>
                                <form method="get" action="{{ route('owner.lease-agreement.index') }}" class="d-flex align-items-center gap-2">
                                    <label class="small cx-muted mb-0" for="cxLeaseYear">{{ __('Leases starting in') }}</label>
                                    <select class="form-select form-select-sm w-auto" id="cxLeaseYear" name="year" onchange="this.form.submit()">
                                        @foreach ($years as $y)
                                            <option value="{{ $y }}" @selected($year === $y)>{{ $y }}</option>
                                        @endforeach
                                    </select>
                                    <noscript><button type="submit" class="cx-btn cx-btn--ghost cx-btn--sm">{{ __('Show') }}</button></noscript>
                                </form>
                            </div>
                            @if ($rows->isEmpty())
                                <div class="cx-empty"><span class="iconify" data-icon="solar:document-text-bold-duotone"></span>
                                    <p>{{ __('You have no active tenants yet.') }}</p></div>
                            @else
                                <div class="cx-table-wrap">
                                    <table class="cx-table cx-table--nowrap">
                                        <thead>
                                            <tr>
                                                <th>{{ __('Tenant') }}</th>
                                                <th>{{ __('Unit') }}</th>
                                                <th>{{ __('Lease') }}</th>
                                                <th class="text-end">{{ __('Rent') }}</th>
                                                <th class="text-end">{{ __('Deposit') }}</th>
                                                <th class="text-end">{{ __('Actions') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($rows as $r)
                                                <tr id="tenant-{{ $r->id }}" @if ($focus === (int) $r->id) class="cx-row-focus" style="background: var(--cx-amber-50, #fff7e6)" @endif>
                                                    <td><a href="{{ route('owner.tenant.details', [$r->id, 'tab' => 'profile']) }}">{{ $r->name }}</a>
                                                        @unless ($r->is_active)<div class="small cx-muted">{{ __('Moved out') }}</div>@endunless</td>
                                                    <td>{{ $r->unit_name }} <span class="cx-muted">· {{ $r->property_name }}</span></td>
                                                    <td>
                                                        @if ($r->agreement_id)
                                                            {{ \Carbon\Carbon::parse($r->start_date)->format('d M Y') }} – {{ \Carbon\Carbon::parse($r->end_date)->format('d M Y') }}
                                                            <div class="small cx-muted">{{ $r->reference }}</div>
                                                        @else
                                                            <span class="cx-status cx-status--warning">{{ __('No lease issued') }}</span>
                                                        @endif
                                                    </td>
                                                    <td class="text-end">{{ cxMoney($r->agreement_id ? $r->rent : $r->general_rent) }}</td>
                                                    <td class="text-end">
                                                        @if ($r->agreement_id && (float) $r->deposit > 0)
                                                            {{ cxMoney($r->deposit) }}
                                                        @elseif ($r->agreement_id)
                                                            <span class="cx-muted">{{ __('None') }}</span>
                                                        @else
                                                            <span class="cx-muted">—</span>
                                                        @endif
                                                    </td>
                                                    <td class="text-end">
                                                        <div class="d-inline-flex gap-2">
                                                            @if ($r->agreement_id)
                                                                <a class="cx-btn cx-btn--ghost cx-btn--sm" href="{{ route('owner.lease-agreement.print', $r->agreement_id) }}" target="_blank" rel="noopener">
                                                                    <span class="iconify" data-icon="solar:file-download-linear"></span>{{ __('View / PDF') }}</a>
                                                            @endif
                                                            @if ($r->agreement_id && $r->is_active)
                                                                <button type="button" class="cx-btn cx-btn--ghost cx-btn--sm" data-lease-edit
                                                                        data-tenant="{{ $r->id }}" data-name="{{ $r->name }}"
                                                                        data-terms="{{ json_encode(['start_date' => $r->start_date, 'end_date' => $r->end_date, 'rent' => (float) $r->rent, 'charge_deposit' => (float) $r->deposit > 0, 'deposit' => (float) $r->deposit > 0 ? (float) $r->deposit : null, 'due_day' => (int) $r->due_day, 'late_fee' => (float) $r->late_fee, 'late_fee_type' => (int) $r->late_fee_type, 'occupants' => $r->occupants, 'utilities' => $r->utilities, 'extra_terms' => $r->extra_terms]) }}">
                                                                    {{ __('Edit') }}</button>
                                                                <button type="button" class="cx-btn cx-btn--ghost cx-btn--sm" data-lease-withdraw="{{ $r->agreement_id }}" data-ref="{{ $r->reference }}">{{ __('Withdraw') }}</button>
                                                            @elseif ($r->is_active)
                                                                <button type="button" class="cx-btn cx-btn--primary cx-btn--sm" data-lease-edit data-tenant="{{ $r->id }}" data-name="{{ $r->name }}">{{ __('Issue lease') }}</button>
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
                        <p class="small cx-muted">
                            {{ __('Saving a lease also sets the tenant\'s lease dates, deposit and due day. If the lease rent differs, it is billed from the first month not billed yet. Changing the tenant\'s rent later (on the tenant or when renewing) updates the lease too.') }}
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="cxLeaseModal" tabindex="-1" aria-labelledby="cxLeaseTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <form class="modal-content cx-pay-modal" id="cxLeaseForm" novalidate>
                <div class="modal-header">
                    <div>
                        <h4 class="modal-title" id="cxLeaseTitle">{{ __('Lease agreement') }}</h4>
                        <p class="cx-panel__sub mb-0" data-lease-name></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"><span class="iconify" data-icon="solar:close-circle-linear"></span></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxLStart">{{ __('Lease starts') }}</label>
                            <input type="date" class="form-control" id="cxLStart" name="start_date" required>
                        </div>
                        <div class="col-sm-6">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxLEnd">{{ __('Lease ends') }}</label>
                            <input type="date" class="form-control" id="cxLEnd" name="end_date" required>
                        </div>
                        <div class="col-sm-4">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxLRent">{{ __('Monthly rent') }}</label>
                            <input type="number" class="form-control" id="cxLRent" name="rent" step="0.01" min="0.01" required>
                        </div>
                        <div class="col-sm-4">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" id="cxLChargeDep" name="charge_deposit" value="1">
                                <label class="form-check-label label-text-title color-heading font-medium" for="cxLChargeDep">{{ __('Charge a deposit') }}</label>
                            </div>
                            <input type="number" class="form-control" id="cxLDeposit" name="deposit" step="0.01" min="0.01" disabled
                                   aria-label="{{ __('Deposit amount') }}" placeholder="{{ __('No deposit') }}" aria-describedby="cxLDepHelp">
                        </div>
                        <div class="col-sm-4">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxLDue">{{ __('Rent due on day') }}</label>
                            <input type="number" class="form-control" id="cxLDue" name="due_day" min="1" max="28" required>
                        </div>
                        <div class="col-sm-4">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxLLate">{{ __('Late fee') }}</label>
                            <input type="number" class="form-control" id="cxLLate" name="late_fee" step="0.01" min="0">
                        </div>
                        <div class="col-sm-4">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxLLateType">{{ __('Late fee is') }}</label>
                            <select class="form-select" id="cxLLateType" name="late_fee_type">
                                <option value="{{ TYPE_FIXED }}">{{ __('A fixed amount') }}</option>
                                <option value="{{ TYPE_PERCENTAGE }}">{{ __('A % of the rent') }}</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxLOcc">{{ __('Who will live in the unit') }}</label>
                            <input type="text" class="form-control" id="cxLOcc" name="occupants" maxlength="255">
                        </div>
                        <div class="col-12">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxLUtil">{{ __('Utilities the tenant pays for') }}</label>
                            <input type="text" class="form-control" id="cxLUtil" name="utilities" maxlength="255">
                        </div>
                        <div class="col-12">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxLExtra">{{ __('Extra terms for this tenant') }} <span class="cx-muted small">({{ __('optional') }})</span></label>
                            <textarea class="form-control" id="cxLExtra" name="extra_terms" rows="3" maxlength="{{ \App\Services\LeaseAgreementService::MAX_EXTRA }}"
                                      placeholder="{{ __('e.g. One small dog allowed. Parking bay 12 included.') }}"></textarea>
                        </div>
                    </div>
                    <p class="small cx-muted mt-3 mb-0" id="cxLDepHelp">{{ __('Ticked: the tenant is invoiced for the deposit once and the lease has a deposit clause. Not ticked: no deposit is charged and the clause is left out.') }}</p>
                    <p class="text-danger small mt-3 mb-0" data-lease-error role="alert" hidden></p>
                </div>
                <div class="modal-footer justify-content-end gap-2">
                    <button type="button" class="cx-btn cx-btn--ghost" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="cx-btn cx-btn--primary">{{ __('Save and view lease') }}</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('script')
<script>
(function () {
    'use strict';
    var root = document.getElementById('cxLeaseDocs');
    if (!root) return;
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;
    var t = {
        failed: @json(__('Something went wrong. Please try again.')),
        issueTitle: @json(__('Issue leases to all tenants?')),
        issueText: @json(__('Every active tenant without a lease starting on this date gets one, and is told it is ready under Documents.')),
        issueYes: @json(__('Yes, issue them')),
        withdrawTitle: @json(__('Withdraw lease :ref?')),
        withdrawText: @json(__('The tenant will no longer see it. Their lease dates and rent stay as they are.')),
        withdrawYes: @json(__('Yes, withdraw')),
        no: @json(__('Cancel'))
    };

    function send(url, body) {
        return fetch(url, { method: 'POST', body: body, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok && j.status !== false, j: j }; }); });
    }
    function firstError(j) {
        if (j && j.errors) { var k = Object.keys(j.errors)[0]; if (k) return j.errors[k][0]; }
        return (j && j.message) || t.failed;
    }
    function confirmBox(title, text, yes) {
        if (!window.Swal) return Promise.resolve(window.confirm(title + '\n\n' + text));
        return Swal.fire({ title: title, text: text, icon: 'question', showCancelButton: true, confirmButtonText: yes, cancelButtonText: t.no })
            .then(function (r) { return !!(r.isConfirmed || r.value); }); // SweetAlert2 v9 reports value, v10+ isConfirmed
    }
    function toast(ok, msg) { if (window.toastr) toastr[ok ? 'success' : 'error'](msg); else alert(msg); }
    function url(name, id) { return root.dataset[name].replace('@', id); }

    // Issue to everyone
    var all = document.getElementById('cxIssueAll');
    all.addEventListener('submit', function (e) {
        e.preventDefault();
        confirmBox(t.issueTitle, t.issueText, t.issueYes).then(function (yes) {
            if (!yes) return;
            var btn = all.querySelector('[type=submit]'); btn.disabled = true;
            send(all.action, new FormData(all)).then(function (res) {
                toast(res.ok, res.ok ? res.j.message : firstError(res.j));
                if (res.ok) setTimeout(function () { location.reload(); }, 900); else btn.disabled = false;
            }).catch(function () { toast(false, t.failed); btn.disabled = false; });
        });
    });

    // Issue or edit one
    var modalEl = document.getElementById('cxLeaseModal');
    var modal = window.bootstrap ? bootstrap.Modal.getOrCreateInstance(modalEl) : null;
    var form = document.getElementById('cxLeaseForm');
    var err = form.querySelector('[data-lease-error]');
    var tenantId = null;
    var depOn = document.getElementById('cxLChargeDep');
    var depAmt = document.getElementById('cxLDeposit');
    function syncDeposit() {
        depAmt.disabled = !depOn.checked;
        depAmt.required = depOn.checked;
        depAmt.placeholder = depOn.checked ? '' : @json(__('No deposit'));
    }
    depOn.addEventListener('change', function () { syncDeposit(); if (depOn.checked) depAmt.focus(); });
    function fill(terms) {
        Object.keys(terms).forEach(function (k) {
            var el = form.elements[k];
            if (!el) return;
            if (el.type === 'checkbox') el.checked = !!terms[k];
            else el.value = terms[k] === null || terms[k] === undefined ? '' : terms[k];
        });
        syncDeposit();
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-lease-edit]');
        if (!b) return;
        tenantId = b.dataset.tenant;
        form.reset(); syncDeposit(); err.hidden = true;
        modalEl.querySelector('[data-lease-name]').textContent = b.dataset.name;
        if (b.dataset.terms) {
            fill(JSON.parse(b.dataset.terms)); modal && modal.show();
        } else {
            var start = document.getElementById('cxAllStart').value;
            fetch(url('termsUrl', tenantId) + '?start=' + encodeURIComponent(start), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.json(); })
                .then(function (j) { fill(j.data || {}); modal && modal.show(); })
                .catch(function () { toast(false, t.failed); });
        }
    });
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        err.hidden = true;
        var btn = form.querySelector('[type=submit]'); btn.disabled = true;
        // Open the tab now so the browser does not block it as a pop-up.
        var win = window.open('', '_blank');
        send(url('storeUrl', tenantId), new FormData(form)).then(function (res) {
            btn.disabled = false;
            if (!res.ok) { if (win) win.close(); err.textContent = firstError(res.j); err.hidden = false; return; }
            if (win) win.location = res.j.data.url;
            toast(true, res.j.message);
            setTimeout(function () { location.reload(); }, 900);
        }).catch(function () { if (win) win.close(); btn.disabled = false; err.textContent = t.failed; err.hidden = false; });
    });

    // Withdraw
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-lease-withdraw]');
        if (!b) return;
        confirmBox(t.withdrawTitle.replace(':ref', b.dataset.ref), t.withdrawText, t.withdrawYes).then(function (yes) {
            if (!yes) return;
            send(url('withdrawUrl', b.dataset.leaseWithdraw), new FormData()).then(function (res) {
                toast(res.ok, res.ok ? res.j.message : firstError(res.j));
                if (res.ok) setTimeout(function () { location.reload(); }, 700);
            });
        });
    });

    var focus = root.querySelector('.cx-row-focus');
    if (focus) focus.scrollIntoView({ block: 'center' });
})();
</script>
@endpush
