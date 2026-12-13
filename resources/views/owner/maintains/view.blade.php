@php
    $m = $maintenanceRequest;
    $roleNames = [USER_ROLE_OWNER => __('Owner'), USER_ROLE_TENANT => __('Tenant'), USER_ROLE_MAINTAINER => __('Maintainer'), USER_ROLE_ADMIN => __('Admin'), USER_ROLE_TEAM_MEMBER => __('Team Member')];
    $by = trim($m->first_name . ' ' . $m->last_name);
    $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d M Y') : '—';
@endphp
<div class="modal-header">
    <div>
        <h4 class="modal-title">{{ __('Maintenance request') }} {{ $m->request_id }}</h4>
        <p class="cx-panel__sub mb-0">{{ $m->issue_name }}</p>
    </div>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"><span
            class="iconify" data-icon="solar:close-circle-linear"></span></button>
</div>
<div class="modal-body">
    <dl class="cx-mr-view">
        <div><dt>{{ __('Status') }}</dt><dd>{!! \App\Services\MaintenanceRequestService::statusLabel($m->status) !!}</dd></div>
        <div><dt>{{ __('Reported by') }}</dt><dd>{{ $by !== '' ? $by : '—' }}@if (isset($roleNames[$m->role])) <span class="cx-muted">({{ $roleNames[$m->role] }})</span>@endif</dd></div>
        <div><dt>{{ __('Property') }}</dt><dd>{{ $m->property_name ?? '—' }}</dd></div>
        <div><dt>{{ __('Unit') }}</dt><dd>{{ $m->unit_name ?? '—' }}</dd></div>
        <div><dt>{{ __('Reported on') }}</dt><dd>{{ $fmt($m->created_date ?? $m->created_at) }}</dd></div>
        <div><dt>{{ __('Resolved on') }}</dt><dd>{{ $fmt($m->resolved_date) }}</dd></div>
        <div><dt>{{ __('Cost') }}</dt><dd>{{ (float) $m->amount > 0 ? cxMoney($m->amount) : '—' }}</dd></div>
        <div class="cx-mr-view__wide"><dt>{{ __('Details') }}</dt><dd class="cx-mr-view__details">{{ $m->details }}</dd></div>
        @if ($m->attach_id && $m->fileAttachFile)
            <div><dt>{{ __('Photo or file') }}</dt><dd><a href="{{ $m->attach }}" target="_blank" rel="noopener">{{ __('Open attachment') }}</a></dd></div>
        @endif
        @if ($m->invoice_id && $m->fileAttachInvoice)
            <div><dt>{{ __('Invoice') }}</dt><dd><a href="{{ $m->invoice }}" target="_blank" rel="noopener">{{ __('Open invoice') }}</a></dd></div>
        @endif
    </dl>
</div>
<div class="modal-footer justify-content-end">
    <button type="button" class="theme-btn-back" data-bs-dismiss="modal">{{ __('Close') }}</button>
</div>
