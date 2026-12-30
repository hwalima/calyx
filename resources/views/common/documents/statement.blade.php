@extends('common.documents.layout')

@php
    $s = $statement;
    $name = trim(($tenant->first_name ?? '') . ' ' . ($tenant->last_name ?? ''));
    $ageLabels = ['current' => __('Not yet due'), 'd30' => __('1–30 days'), 'd60' => __('31–60 days'), 'd90' => __('61–90 days'), 'd90plus' => __('90+ days')];
    $isTenantView = (int) auth()->user()->role === USER_ROLE_TENANT;
    $invoiceRoute = $isTenantView ? 'tenant.invoice.print' : 'owner.invoice.print';
    $receiptRoute = $isTenantView ? 'tenant.invoice.receipt' : 'owner.invoice.receipt';
@endphp

@section('title', __('Statement') . ' · ' . $name)
@section('heading', __('Statement'))

@section('toolbar')
    @if (!$isTenantView)
        <form method="post" action="{{ route('owner.tenant.statement.email', $tenant->id) }}" style="display:inline;">
            @csrf
            <button type="submit" class="doc-tb-btn"><span class="iconify" data-icon="solar:letter-linear"></span>{{ __('Email tenant') }}</button>
        </form>
    @endif
@endsection

@section('meta')
    <dl class="doc-meta">
        <div><dt>{{ __('Period') }}</dt><dd>{{ $from->format('d M Y') }} – {{ $to->format('d M Y') }}</dd></div>
        <div><dt>{{ __('Account') }}</dt><dd>{{ $name }}</dd></div>
    </dl>
@endsection

@section('body')
    <form class="doc-range" method="get" aria-label="{{ __('Statement period') }}">
        <div class="doc-range__presets">
            @foreach ($presets as $label => [$pf, $pt])
                @php($on = $pf->isSameDay($from) && $pt->isSameDay($to))
                <a href="?from={{ $pf->toDateString() }}&to={{ $pt->toDateString() }}" class="{{ $on ? 'is-on' : '' }}" @if ($on) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </div>
        <label>{{ __('From') }} <input type="date" name="from" value="{{ $from->toDateString() }}"></label>
        <label>{{ __('To') }} <input type="date" name="to" value="{{ $to->toDateString() }}"></label>
        <button type="submit" class="doc-tb-btn">{{ __('Update') }}</button>
    </form>

    <section class="doc-parties doc-parties--two">
        <div>
            <h2>{{ __('Tenant') }}</h2>
            <strong>{{ $name }}</strong>
            @if (!empty($tenant->email))<span>{{ $tenant->email }}</span>@endif
            @if (!empty($tenant->contact_number))<span>{{ $tenant->contact_number }}</span>@endif
        </div>
        <div>
            <h2>{{ __('Property') }}</h2>
            <strong>{{ $tenant->property_name ?? '—' }}@if (!empty($tenant->unit_name)) · {{ $tenant->unit_name }}@endif</strong>
            @if (!empty($tenant->property_address))<span>{{ $tenant->property_address }}</span>@endif
            <span>{{ __('Rent :amount per month', ['amount' => cxMoney($tenant->general_rent ?: 0)]) }}</span>
        </div>
    </section>

    <section class="doc-figures" aria-label="{{ __('Summary') }}">
        <div><span>{{ __('Opening balance') }}</span><strong>{{ cxMoney($s['opening']) }}</strong></div>
        <div><span>{{ __('Charged') }}</span><strong>{{ cxMoney($s['charged']) }}</strong></div>
        <div><span>{{ __('Paid') }}</span><strong>{{ cxMoney($s['paid']) }}</strong></div>
        <div class="doc-figures__due {{ $s['closing'] > 0 ? 'is-owing' : 'is-clear' }}">
            <span>{{ $s['closing'] > 0 ? __('Balance owing') : ($s['closing'] < 0 ? __('In credit') : __('Balance')) }}</span>
            <strong>{{ cxMoney(abs($s['closing'])) }}</strong>
        </div>
    </section>

    <table class="doc-table doc-table--ledger">
        <thead>
            <tr>
                <th>{{ __('Date') }}</th><th>{{ __('Reference') }}</th><th>{{ __('Details') }}</th>
                <th class="num">{{ __('Charges') }}</th><th class="num">{{ __('Payments') }}</th><th class="num">{{ __('Balance') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr class="doc-row-muted">
                <td>{{ $from->format('d M Y') }}</td><td></td><td>{{ __('Opening balance') }}</td><td></td><td></td>
                <td class="num">{{ cxMoney($s['opening']) }}</td>
            </tr>
            @forelse ($s['lines'] as $line)
                <tr class="{{ $line['type'] === 'payment' ? 'doc-row-pay' : '' }}">
                    <td class="nowrap">{{ $line['date']->format('d M Y') }}</td>
                    <td class="nowrap">
                        <a href="{{ route($line['type'] === 'payment' ? $receiptRoute : $invoiceRoute, $line['invoice_id']) }}">{{ $line['ref'] }}</a>
                    </td>
                    <td>{{ $line['description'] }}</td>
                    <td class="num">{{ $line['debit'] ? cxMoney($line['debit']) : '' }}</td>
                    <td class="num">{{ $line['credit'] ? cxMoney($line['credit']) : '' }}</td>
                    <td class="num">{{ cxMoney($line['balance']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="doc-empty">{{ __('No activity in this period.') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <th colspan="3">{{ __('Closing balance at :d', ['d' => $to->format('d M Y')]) }}</th>
                <th class="num">{{ cxMoney($s['charged']) }}</th>
                <th class="num">{{ cxMoney($s['paid']) }}</th>
                <th class="num">{{ cxMoney($s['closing']) }}</th>
            </tr>
        </tfoot>
    </table>

    @if (array_sum($s['ageing']) > 0)
        <section class="doc-ageing">
            <h2>{{ __('Unpaid invoices by age (today)') }}</h2>
            <dl>
                @foreach ($ageLabels as $k => $label)
                    <div class="{{ $s['ageing'][$k] > 0 && $k !== 'current' ? 'is-late' : '' }}"><dt>{{ $label }}</dt><dd>{{ cxMoney($s['ageing'][$k]) }}</dd></div>
                @endforeach
            </dl>
        </section>
    @endif
@endsection
