{{--
    Record payment / Undo payment for invoices.
    Include once on a page. Trigger with:
      <button data-cx-pay="{id}" data-no="INV-1" data-total="$ 5,600.00" data-tenant="Name">
      <button data-cx-unpay="{id}" data-no="INV-1">
--}}
@php
    $cxPayGateways = \App\Models\Gateway::where('owner_user_id', getOwnerUserId())
        ->whereIn('slug', ['cash', 'bank'])
        ->orderByRaw("FIELD(slug, 'bank', 'cash')")
        ->get(['id', 'slug', 'title']);
@endphp
<div class="modal fade" id="cxPayModal" tabindex="-1" aria-labelledby="cxPayModalTitle" aria-hidden="true"
     data-record-url="{{ route('owner.invoice.payment.record', '@') }}"
     data-undo-url="{{ route('owner.invoice.payment.undo', '@') }}"
     data-decline-url="{{ route('owner.invoice.payment.decline', '@') }}">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content cx-pay-modal">
            <form id="cxPayForm" novalidate>
                <div class="modal-header">
                    <div>
                        <h4 class="modal-title" id="cxPayModalTitle">{{ __('Record payment') }}</h4>
                        <p class="cx-panel__sub mb-0"><span data-pay-no></span> <span data-pay-tenant></span></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                        <span class="iconify" data-icon="solar:close-circle-linear"></span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="cx-pay-amount">
                        <span>{{ __('Amount received') }}</span>
                        <strong data-pay-total></strong>
                        <small>{{ __('The full invoice amount is marked as paid.') }}</small>
                    </div>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxPayDate">{{ __('Date paid') }}</label>
                            <input type="date" class="form-control" id="cxPayDate" name="paid_at" max="{{ now()->toDateString() }}" required>
                        </div>
                        <div class="col-12">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxPayMethod">{{ __('Paid by') }}</label>
                            <select class="form-select" id="cxPayMethod" name="gateway_id" required>
                                @foreach ($cxPayGateways as $g)
                                    <option value="{{ $g->id }}">{{ $g->slug === 'bank' ? __('Bank transfer (EFT)') : __('Cash') }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="label-text-title color-heading font-medium mb-2" for="cxPayRef">{{ __('Reference') }} <span class="cx-muted fw-normal">({{ __('optional') }})</span></label>
                            <input type="text" class="form-control" id="cxPayRef" name="reference" maxlength="120" placeholder="{{ __('e.g. bank reference or cash slip number') }}">
                        </div>
                    </div>
                    <p class="cx-pay-error text-danger small mt-3 mb-0" role="alert" hidden></p>
                </div>
                <div class="modal-footer justify-content-end gap-2">
                    <button type="button" class="cx-btn cx-btn--ghost" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="cx-btn cx-btn--primary">
                        <span class="iconify" data-icon="solar:check-circle-linear"></span>{{ __('Record payment') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('script')
<script>
(function () {
    'use strict';
    if (window.__cxPayReady) return;
    window.__cxPayReady = true;

    var modalEl = document.getElementById('cxPayModal');
    if (!modalEl) return;
    var form = document.getElementById('cxPayForm');
    var errEl = form.querySelector('.cx-pay-error');
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || @json(csrf_token());
    var current = null;
    var t = {
        undoTitle: @json(__('Undo this payment?')),
        declineTitle: @json(__('Decline this payment request?')),
        declineText: @json(__('Only do this if the money for :no never arrived. The invoice stays unpaid and the tenant is told.')),
        declineBtn: @json(__('Decline')),
        undoText: @json(__(':no will go back to unpaid and its receipt will no longer be valid. This does not refund any money.')),
        undoBtn: @json(__('Yes, undo payment')),
        cancel: @json(__('Cancel')),
        failed: @json(__('Something went wrong. Please try again.')),
        viewReceipt: @json(__('View receipt'))
    };

    function modal() { return bootstrap.Modal.getOrCreateInstance(modalEl); }

    function refresh() {
        if (window.jQuery && jQuery.fn.dataTable && jQuery.fn.dataTable.tables().length) {
            jQuery.fn.dataTable.tables({ api: true }).ajax.reload(null, false);
        } else {
            setTimeout(function () { location.reload(); }, 700);
        }
    }

    function notify(ok, msg) {
        if (window.toastr) { ok ? toastr.success(msg) : toastr.error(msg); } else { alert(msg); }
    }

    function post(url, body) {
        return fetch(url, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: body || new FormData()
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; });
        });
    }

    function firstError(j) {
        if (j && j.errors) { var k = Object.keys(j.errors)[0]; if (k) return j.errors[k][0]; }
        return (j && j.message) || t.failed;
    }

    document.addEventListener('click', function (e) {
        var pay = e.target.closest('[data-cx-pay]');
        if (pay) {
            e.preventDefault();
            current = pay.getAttribute('data-cx-pay');
            form.reset();
            errEl.hidden = true;
            modalEl.querySelector('[data-pay-no]').textContent = pay.dataset.no || '';
            modalEl.querySelector('[data-pay-tenant]').textContent = pay.dataset.tenant ? '· ' + pay.dataset.tenant : '';
            modalEl.querySelector('[data-pay-total]').textContent = pay.dataset.total || '';
            var today = new Date(); today.setMinutes(today.getMinutes() - today.getTimezoneOffset());
            form.paid_at.value = today.toISOString().slice(0, 10);
            modal().show();
            return;
        }
        var decline = e.target.closest('[data-cx-decline]');
        if (decline) {
            e.preventDefault();
            var did = decline.getAttribute('data-cx-decline');
            var dtext = t.declineText.replace(':no', decline.dataset.no || '');
            var dgo = function () {
                post(modalEl.dataset.declineUrl.replace('@', did)).then(function (res) {
                    notify(res.ok, res.ok ? res.j.message : firstError(res.j));
                    if (res.ok) refresh();
                }).catch(function () { notify(false, t.failed); });
            };
            if (window.Swal) {
                Swal.fire({ title: t.declineTitle, text: dtext, icon: 'warning', showCancelButton: true,
                    confirmButtonText: t.declineBtn, cancelButtonText: t.cancel, confirmButtonColor: '#c8372d' })
                    .then(function (r) { if (r.isConfirmed || r.value) dgo(); });
            } else if (confirm(t.declineTitle + '\n\n' + dtext)) {
                dgo();
            }
            return;
        }
        var undo = e.target.closest('[data-cx-unpay]');
        if (undo) {
            e.preventDefault();
            var id = undo.getAttribute('data-cx-unpay');
            var text = t.undoText.replace(':no', undo.dataset.no || '');
            var go = function () {
                post(modalEl.dataset.undoUrl.replace('@', id)).then(function (res) {
                    notify(res.ok, res.ok ? res.j.message : firstError(res.j));
                    if (res.ok) refresh();
                }).catch(function () { notify(false, t.failed); });
            };
            if (window.Swal) {
                Swal.fire({ title: t.undoTitle, text: text, icon: 'warning', showCancelButton: true,
                    confirmButtonText: t.undoBtn, cancelButtonText: t.cancel, confirmButtonColor: '#c8372d' })
                    .then(function (r) { if (r.isConfirmed || r.value) go(); });
            } else if (confirm(t.undoTitle + '\n\n' + text)) {
                go();
            }
        }
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!current) return;
        var btn = form.querySelector('[type="submit"]');
        btn.disabled = true;
        errEl.hidden = true;
        post(modalEl.dataset.recordUrl.replace('@', current), new FormData(form)).then(function (res) {
            btn.disabled = false;
            if (!res.ok) { errEl.textContent = firstError(res.j); errEl.hidden = false; return; }
            modal().hide();
            notify(true, res.j.message + (res.j.data && res.j.data.receipt_no ? ' ' + res.j.data.receipt_no : ''));
            refresh();
        }).catch(function () { btn.disabled = false; errEl.textContent = t.failed; errEl.hidden = false; });
    });
})();
</script>
@endpush
