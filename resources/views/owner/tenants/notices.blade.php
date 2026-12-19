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
                                    <h3 class="mb-sm-0">{{ __('Tenant notices') }}</h3>
                                </div>
                                <div class="page-title-right">
                                    <ol class="breadcrumb mb-0">
                                        <li class="breadcrumb-item"><a href="{{ route('owner.dashboard') }}">{{ __('Dashboard') }}</a></li>
                                        <li class="breadcrumb-item"><a href="{{ route('owner.tenant.index') }}">{{ __('Tenants') }}</a></li>
                                        <li class="breadcrumb-item active" aria-current="page">{{ __('Tenant notices') }}</li>
                                    </ol>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="cx-arrears" id="cxNotices" data-defaults-url="{{ route('owner.notices.defaults', '@') }}"
                         data-store-url="{{ route('owner.notices.store', '@') }}" data-withdraw-url="{{ route('owner.notices.withdraw', '@') }}"
                         data-focus-tenant="{{ $focusTenant ?: '' }}">

                        <section class="cx-panel">
                            <div class="cx-panel__head">
                                <div>
                                    <h3 class="cx-panel__title">{{ __('Send a tenant a formal notice') }}</h3>
                                    <p class="cx-panel__sub mb-0">
                                        {{ __('Letters are filled in from the tenant\'s lease and account, signed with your signature, and shown to the tenant under Documents.') }}
                                        @unless (\App\Support\DocumentOwner::info((int) getOwnerUserId())->signature)
                                            <a href="{{ route('profile') }}#signature">{{ __('Add your signature') }}</a>
                                        @endunless
                                    </p>
                                </div>
                                <button type="button" class="cx-btn cx-btn--primary" data-notice-new @disabled($tenants->isEmpty())>
                                    <span class="iconify" data-icon="solar:letter-linear"></span>{{ __('Issue a notice') }}
                                </button>
                            </div>
                            <ol class="cx-notice-steps">
                                <li><strong>{{ __('Letter of demand or notice of breach') }}</strong> <span>{{ __('The tenant gets 20 business days to pay or put it right.') }}</span></li>
                                <li><strong>{{ __('Notice of cancellation and to vacate') }}</strong> <span>{{ __('If it was not put right, cancel the lease and give a date to move out.') }}</span></li>
                                <li><strong>{{ __('Eviction') }}</strong> <span>{{ __('If the tenant stays on, only a court can order an eviction. Get legal advice for this step.') }}</span></li>
                            </ol>
                        </section>

                        <section class="cx-panel">
                            <div class="cx-panel__head">
                                <h3 class="cx-panel__title">{{ __('Issued notices') }} <span class="cx-count">{{ $rows->count() }}</span></h3>
                                <form method="get" action="{{ route('owner.notices.index') }}" class="d-flex align-items-center gap-2">
                                    <label class="small cx-muted mb-0" for="cxNoticeType">{{ __('Show') }}</label>
                                    <select class="form-select form-select-sm w-auto" id="cxNoticeType" name="type" onchange="this.form.submit()">
                                        <option value="">{{ __('All notices') }}</option>
                                        @foreach ($types as $k => $label)
                                            <option value="{{ $k }}" @selected($type === $k)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <noscript><button type="submit" class="cx-btn cx-btn--ghost cx-btn--sm">{{ __('Show') }}</button></noscript>
                                </form>
                            </div>
                            @if ($rows->isEmpty())
                                <div class="cx-empty"><span class="iconify" data-icon="solar:letter-bold-duotone"></span>
                                    <p>{{ $type ? __('No notices of this kind yet.') : __('No notices issued yet.') }}</p></div>
                            @else
                                <div class="cx-table-wrap">
                                    <table class="cx-table cx-notice-table">
                                        <thead>
                                            <tr>
                                                <th>{{ __('Notice') }}</th>
                                                <th>{{ __('Tenant') }}</th>
                                                <th>{{ __('Date') }}</th>
                                                <th>{{ __('Deadline') }}</th>
                                                <th class="text-end">{{ __('Amount') }}</th>
                                                <th class="text-end">{{ __('Actions') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($rows as $r)
                                                @php($deadline = $r->remedy_by ?: $r->vacate_by)
                                                <tr>
                                                    <td>{{ $r->title }}<div class="small cx-muted">{{ $r->reference }}</div></td>
                                                    <td><a href="{{ route('owner.tenant.details', [$r->tenant_id, 'tab' => 'profile']) }}">{{ $r->name }}</a>
                                                        <div class="small cx-muted">{{ $r->unit_name }} · {{ $r->property_name }}@if ((int) $r->tenant_status !== TENANT_STATUS_ACTIVE) · {{ __('Moved out') }}@endif</div></td>
                                                    <td>{{ \Carbon\Carbon::parse($r->notice_date)->format('d M Y') }}</td>
                                                    <td>
                                                        @if ($deadline)
                                                            @php($d = \Carbon\Carbon::parse($deadline))
                                                            {{ $r->remedy_by ? __('Put right by') : __('Move out by') }} {{ $d->format('d M Y') }}
                                                            @if ($d->isPast() && !$d->isToday())
                                                                <div><span class="cx-status cx-status--warning">{{ __('Passed') }}</span></div>
                                                            @endif
                                                        @else
                                                            <span class="cx-muted">—</span>
                                                        @endif
                                                    </td>
                                                    <td class="text-end">{!! $r->amount_owed ? e(cxMoney($r->amount_owed)) : '<span class="cx-muted">—</span>' !!}</td>
                                                    <td class="text-end">
                                                        <div class="d-inline-flex gap-2">
                                                            <a class="cx-btn cx-btn--ghost cx-btn--sm" href="{{ route('owner.notices.print', $r->id) }}" target="_blank" rel="noopener">
                                                                <span class="iconify" data-icon="solar:file-download-linear"></span>{{ __('View / PDF') }}</a>
                                                            @if (in_array($r->type, ['arrears', 'breach'], true) && (int) $r->tenant_status === TENANT_STATUS_ACTIVE)
                                                                <button type="button" class="cx-btn cx-btn--ghost cx-btn--sm" data-notice-new data-tenant="{{ $r->tenant_id }}"
                                                                        data-type="cancellation" data-previous="{{ $r->id }}">{{ __('Cancel lease') }}</button>
                                                            @endif
                                                            <button type="button" class="cx-btn cx-btn--ghost cx-btn--sm" data-notice-withdraw="{{ $r->id }}" data-ref="{{ $r->reference }}">{{ __('Withdraw') }}</button>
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
                            {{ __('Notices follow the usual South African process (Consumer Protection Act, Rental Housing Act and PIE Act). Business days skip weekends but not public holidays, so move the date if a holiday falls in between. Calyx does not give legal advice.') }}
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="cxNoticeModal" tabindex="-1" aria-labelledby="cxNoticeTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <form class="modal-content cx-pay-modal" id="cxNoticeForm" novalidate>
                <div class="modal-header">
                    <div>
                        <h4 class="modal-title" id="cxNoticeTitle">{{ __('Issue a notice') }}</h4>
                        <p class="cx-panel__sub mb-0">{{ __('Check the figures and dates before you issue it. The tenant is told straight away.') }}</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"><span class="iconify" data-icon="solar:close-circle-linear"></span></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxNTenant">{{ __('Tenant') }}</label>
                            <select class="form-select" id="cxNTenant" required>
                                <option value="">{{ __('Choose a tenant') }}</option>
                                @foreach ($tenants as $t)
                                    <option value="{{ $t->id }}">{{ $t->name }} · {{ $t->unit_name }}, {{ $t->property_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxNType">{{ __('Notice') }}</label>
                            <select class="form-select" id="cxNType" name="type" required>
                                @foreach ($types as $k => $label)
                                    <option value="{{ $k }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-sm-4">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxNDate">{{ __('Date of notice') }}</label>
                            <input type="date" class="form-control" id="cxNDate" name="notice_date" value="{{ now()->toDateString() }}" required>
                        </div>
                        <div class="col-sm-4" data-for="arrears">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxNAmount">{{ __('Amount owed') }}</label>
                            <input type="number" class="form-control" id="cxNAmount" name="amount_owed" step="0.01" min="0.01">
                        </div>
                        <div class="col-sm-4" data-for="arrears breach">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxNRemedy">{{ __('Pay or put right by') }}</label>
                            <input type="date" class="form-control" id="cxNRemedy" name="remedy_by">
                        </div>
                        <div class="col-sm-4" data-for="cancellation non_renewal">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxNVacate">{{ __('Move out by') }}</label>
                            <input type="date" class="form-control" id="cxNVacate" name="vacate_by">
                        </div>
                        <div class="col-12" data-for="arrears">
                            <div class="cx-notice-owed" data-owed></div>
                        </div>
                        <div class="col-12" data-for="cancellation">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxNPrev">{{ __('Earlier notice that was not complied with') }}</label>
                            <select class="form-select" id="cxNPrev" name="previous_notice_id"></select>
                        </div>
                        <div class="col-12">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxNDetails" data-details-label></label>
                            <textarea class="form-control" id="cxNDetails" name="details" rows="4" maxlength="{{ \App\Services\TenantNoticeService::MAX_DETAILS }}"></textarea>
                        </div>
                    </div>
                    <p class="small cx-muted mt-3 mb-0" data-notice-help></p>
                    <p class="text-danger small mt-3 mb-0" data-notice-error role="alert" hidden></p>
                </div>
                <div class="modal-footer justify-content-end gap-2">
                    <button type="button" class="cx-btn cx-btn--ghost" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="cx-btn cx-btn--primary">{{ __('Issue and view notice') }}</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('script')
<script>
(function () {
    'use strict';
    var root = document.getElementById('cxNotices');
    if (!root) return;
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;
    var t = {
        failed: @json(__('Something went wrong. Please try again.')),
        withdrawTitle: @json(__('Withdraw notice :ref?')),
        withdrawText: @json(__('The tenant will no longer see it. If it was already delivered, it still counts as delivered.')),
        withdrawYes: @json(__('Yes, withdraw')),
        no: @json(__('Cancel')),
        noPrev: @json(__('None: I give the reason below')),
        owed: @json(__('From your records: :amount unpaid across :n invoices due by this date.')),
        owedOne: @json(__('From your records: :amount unpaid on 1 invoice due by this date.')),
        owedNone: @json(__('Your records show nothing unpaid that was due by this date.')),
        leaseEnd: @json(__('The tenant\'s lease ends on :date.')),
        labels: {
            arrears: @json(__('Anything to add (optional)')),
            breach: @json(__('What the tenant must put right')),
            cancellation: @json(__('Reason for cancelling (needed if there is no earlier notice)')),
            non_renewal: @json(__('Anything to add (optional)'))
        },
        placeholders: {
            arrears: '',
            breach: @json(__('e.g. A dog has been kept at the unit since March without consent, against clause 7 of the lease.')),
            cancellation: '',
            non_renewal: @json(__('e.g. The unit is being renovated from February.'))
        },
        help: {
            arrears: @json(__('Gives the tenant 20 business days to pay. If they do not, issue a notice of cancellation from the list.')),
            breach: @json(__('Gives the tenant 20 business days to put it right. If they do not, issue a notice of cancellation from the list.')),
            cancellation: @json(__('Cancels the lease and gives a date to move out. It tells the tenant that only a court can evict them.')),
            non_renewal: @json(__('Use this 40 to 80 business days before a fixed-term lease ends, or with at least one full calendar month\'s notice for a month-to-month lease.'))
        }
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
    function money(n) { return Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function fmtDate(s) { return s ? new Date(s + 'T00:00:00').toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : ''; }

    var modalEl = document.getElementById('cxNoticeModal');
    var modal = window.bootstrap ? bootstrap.Modal.getOrCreateInstance(modalEl) : null;
    var form = document.getElementById('cxNoticeForm');
    var err = form.querySelector('[data-notice-error]');
    var tenant = document.getElementById('cxNTenant');
    var type = document.getElementById('cxNType');
    var date = document.getElementById('cxNDate');
    var prev = document.getElementById('cxNPrev');
    var details = document.getElementById('cxNDetails');
    var wantPrev = null;
    var seq = 0;

    function showFields() {
        var k = type.value;
        form.querySelectorAll('[data-for]').forEach(function (el) {
            var on = el.dataset.for.split(' ').indexOf(k) !== -1;
            el.hidden = !on;
            el.querySelectorAll('input,select').forEach(function (i) { i.disabled = !on; });
        });
        form.querySelector('[data-details-label]').textContent = t.labels[k];
        details.placeholder = t.placeholders[k] || '';
        details.required = k === 'breach';
        document.getElementById('cxNAmount').required = k === 'arrears';
        document.getElementById('cxNRemedy').required = k === 'arrears' || k === 'breach';
        document.getElementById('cxNVacate').required = k === 'cancellation' || k === 'non_renewal';
    }

    // Fill the amount, dates and earlier notices from the tenant's records.
    function load() {
        showFields();
        if (!tenant.value) return;
        var mine = ++seq;
        fetch(url('defaultsUrl', tenant.value) + '?type=' + encodeURIComponent(type.value) + '&date=' + encodeURIComponent(date.value),
            { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (mine !== seq) return;
                var d = j.data || {};
                form.elements.remedy_by.value = d.remedy_by || '';
                form.elements.vacate_by.value = d.vacate_by || '';
                form.elements.amount_owed.value = d.amount_owed || '';
                var owed = form.querySelector('[data-owed]');
                owed.textContent = d.lines && d.lines.length
                    ? (d.lines.length === 1 ? t.owedOne : t.owed).replace(':amount', money(d.amount_owed)).replace(':n', d.lines.length)
                    : t.owedNone;
                prev.innerHTML = '';
                var none = new Option(t.noPrev, ''); prev.add(none);
                (d.previous || []).forEach(function (p) { prev.add(new Option(p.label, p.id)); });
                if (wantPrev) { prev.value = wantPrev; wantPrev = null; }
                else if (d.previous && d.previous.length) prev.selectedIndex = 1;
                var help = t.help[type.value];
                if (type.value === 'non_renewal' && d.lease_end) help += ' ' + t.leaseEnd.replace(':date', fmtDate(d.lease_end));
                form.querySelector('[data-notice-help]').textContent = help;
            })
            .catch(function () { toast(false, t.failed); });
    }
    [tenant, type, date].forEach(function (el) { el.addEventListener('change', load); });

    function open(tenantId, kind, previousId) {
        form.reset(); err.hidden = true;
        date.value = @json(now()->toDateString());
        tenant.value = tenantId || '';
        type.value = kind || 'arrears';
        wantPrev = previousId || null;
        prev.innerHTML = '';
        form.querySelector('[data-owed]').textContent = '';
        form.querySelector('[data-notice-help]').textContent = t.help[type.value];
        load();
        modal && modal.show();
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-notice-new]');
        if (b) open(b.dataset.tenant, b.dataset.type, b.dataset.previous);
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        err.hidden = true;
        if (!tenant.value) { err.textContent = @json(__('Choose a tenant.')); err.hidden = false; return; }
        var btn = form.querySelector('[type=submit]'); btn.disabled = true;
        // Open the tab now so the browser does not block it as a pop-up.
        var win = window.open('', '_blank');
        send(url('storeUrl', tenant.value), new FormData(form)).then(function (res) {
            btn.disabled = false;
            if (!res.ok) { if (win) win.close(); err.textContent = firstError(res.j); err.hidden = false; return; }
            if (win) win.location = res.j.data.url;
            toast(true, res.j.message);
            setTimeout(function () { location.reload(); }, 900);
        }).catch(function () { if (win) win.close(); btn.disabled = false; err.textContent = t.failed; err.hidden = false; });
    });

    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-notice-withdraw]');
        if (!b) return;
        confirmBox(t.withdrawTitle.replace(':ref', b.dataset.ref), t.withdrawText, t.withdrawYes).then(function (yes) {
            if (!yes) return;
            send(url('withdrawUrl', b.dataset.noticeWithdraw), new FormData()).then(function (res) {
                toast(res.ok, res.ok ? res.j.message : firstError(res.j));
                if (res.ok) setTimeout(function () { location.reload(); }, 700);
            });
        });
    });

    if (root.dataset.focusTenant) open(root.dataset.focusTenant);
})();
</script>
@endpush
