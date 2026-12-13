{{-- "Bill rent": preview one month's rent invoices for every active tenant, then create them. --}}
@php($cxRunMonths = \App\Services\RentBillingService::monthOptions())
<div class="modal fade" id="cxRentRunModal" tabindex="-1" aria-labelledby="cxRentRunTitle" aria-hidden="true"
     data-preview-url="{{ route('owner.invoice.rent-run.preview') }}"
     data-store-url="{{ route('owner.invoice.rent-run.store') }}">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content cx-pay-modal">
            <div class="modal-header">
                <div>
                    <h4 class="modal-title" id="cxRentRunTitle">{{ __('Bill rent') }}</h4>
                    <p class="cx-panel__sub mb-0">{{ __('Creates one rent invoice for every active tenant who has not been billed for the month and sends it to them. No tax is added.') }}</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                    <span class="iconify" data-icon="solar:close-circle-linear"></span>
                </button>
            </div>
            <div class="modal-body">
                <div class="d-flex align-items-end gap-3 flex-wrap mb-3">
                    <div>
                        <label class="label-text-title color-heading font-medium mb-2" for="cxRunMonth">{{ __('Month') }}</label>
                        <select class="form-select" id="cxRunMonth">
                            @foreach ($cxRunMonths as $ym => $label)
                                <option value="{{ $ym }}" @selected($ym === now()->format('Y-m'))>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="cx-pay-amount mb-0 flex-grow-1">
                        <span data-run-summary>{{ __('Loading…') }}</span>
                        <strong data-run-total>—</strong>
                    </div>
                </div>
                <p class="small cx-muted mb-3" data-run-email hidden></p>
                <p class="text-danger small" data-run-error role="alert" hidden></p>
                <div class="table-responsive" data-run-bill-wrap>
                    <table class="cx-table cx-table--nowrap">
                        <thead><tr>
                            <th>{{ __('Tenant') }}</th><th>{{ __('Property') }}</th><th>{{ __('Due') }}</th><th class="text-end">{{ __('Rent') }}</th>
                        </tr></thead>
                        <tbody data-run-bill></tbody>
                    </table>
                </div>
                <details class="mt-3" data-run-skip-wrap hidden>
                    <summary class="cx-muted" data-run-skip-label></summary>
                    <ul class="cx-plain-list mt-2 small" data-run-skip></ul>
                </details>
            </div>
            <div class="modal-footer justify-content-end gap-2">
                <button type="button" class="cx-btn cx-btn--ghost" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                <button type="button" class="cx-btn cx-btn--primary" data-run-go disabled>
                    <span class="iconify" data-icon="solar:bill-list-linear"></span><span data-run-go-label>{{ __('Create invoices') }}</span>
                </button>
            </div>
        </div>
    </div>
</div>

@push('script')
<script>
(function () {
    'use strict';
    var modal = document.getElementById('cxRentRunModal');
    if (!modal) return;
    var $ = function (s) { return modal.querySelector(s); };
    var monthSel = $('#cxRunMonth'), go = $('[data-run-go]'), err = $('[data-run-error]');
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;
    var t = {
        will: @json(__(':n tenants to bill for :month')),
        none: @json(__('Nobody left to bill for :month')),
        skipped: @json(__(':n not billed (show why)')),
        create: @json(__('Create :n invoices')),
        failed: @json(__('Something went wrong. Please try again.')),
        emailOn: @json(__('Each tenant will also be emailed their invoice and get a notification in the app.')),
        emailOff: @json(__('Tenants get a notification in the app. Email is switched off or not set up, so no emails will be sent.'))
    };
    var plan = null;

    function esc(v) { var d = document.createElement('div'); d.textContent = v == null ? '' : v; return d.innerHTML; }

    function load() {
        plan = null; go.disabled = true; err.hidden = true;
        $('[data-run-summary]').textContent = @json(__('Loading…'));
        $('[data-run-total]').textContent = '—';
        fetch(modal.dataset.previewUrl + '?month=' + encodeURIComponent(monthSel.value), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (res) {
                if (!res.ok) throw new Error(res.j.message || t.failed);
                plan = res.j.data;
                var n = plan.bill.length;
                $('[data-run-summary]').textContent = (n ? t.will : t.none).replace(':n', n).replace(':month', plan.label);
                $('[data-run-total]').textContent = n ? plan.total_text : '—';
                $('[data-run-bill]').innerHTML = plan.bill.map(function (r) {
                    return '<tr><td><strong>' + esc(r.tenant) + '</strong>' + (r.note ? '<br><small class="text-warning">' + esc(r.note) + '</small>' : '') + '</td>' +
                        '<td>' + esc(r.property) + ' · ' + esc(r.unit) + '</td><td>' + esc(r.due_text) + '</td>' +
                        '<td class="text-end cx-num">' + esc(r.amount_text) + '</td></tr>';
                }).join('');
                $('[data-run-bill-wrap]').hidden = !n;
                $('[data-run-skip-wrap]').hidden = !plan.skip.length;
                $('[data-run-skip-label]').textContent = t.skipped.replace(':n', plan.skip.length);
                $('[data-run-skip]').innerHTML = plan.skip.map(function (r) {
                    return '<li><span>' + esc(r.tenant) + ' <span class="cx-muted">(' + esc(r.property) + ' · ' + esc(r.unit) + ')</span></span><span class="cx-muted">' + esc(r.reason) + '</span></li>';
                }).join('');
                var em = $('[data-run-email]');
                em.textContent = plan.email_on ? t.emailOn : t.emailOff;
                em.hidden = !n;
                $('[data-run-go-label]').textContent = t.create.replace(':n', n);
                go.disabled = !n;
            })
            .catch(function (e) { err.textContent = e.message || t.failed; err.hidden = false; });
    }

    modal.addEventListener('show.bs.modal', load);
    monthSel.addEventListener('change', load);
    go.addEventListener('click', function () {
        if (!plan) return;
        go.disabled = true;
        var body = new FormData(); body.append('month', plan.month);
        fetch(modal.dataset.storeUrl, { method: 'POST', body: body, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (res) {
                if (!res.ok) throw new Error(res.j.message || t.failed);
                bootstrap.Modal.getOrCreateInstance(modal).hide();
                if (window.toastr) toastr.success(res.j.message);
                if (window.jQuery && jQuery.fn.dataTable) jQuery.fn.dataTable.tables({ api: true }).ajax.reload(null, false);
            })
            .catch(function (e) { go.disabled = false; err.textContent = e.message || t.failed; err.hidden = false; });
    });
})();
</script>
@endpush
