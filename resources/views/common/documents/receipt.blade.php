@extends('common.documents.layout')

@section('title', __('Receipt') . ' ' . $receiptNo)
@section('heading', __('Receipt'))

@section('toolbar')
    @if ((int) auth()->user()->role !== USER_ROLE_TENANT)
        <form method="post" action="{{ route('owner.invoice.receipt.email', $invoice->id) }}" style="display:inline;">
            @csrf
            <button type="submit" class="doc-tb-btn"><span class="iconify" data-icon="solar:letter-linear"></span>{{ __('Email tenant') }}</button>
        </form>
    @endif
    <a class="doc-tb-btn" href="{{ $invoiceUrl }}"><span class="iconify" data-icon="solar:document-text-linear"></span>{{ __('Invoice') }}</a>
    <a class="doc-tb-btn" href="{{ $statementUrl }}"><span class="iconify" data-icon="solar:document-text-linear"></span>{{ __('Statement') }}</a>
@endsection

@section('meta')
    <dl class="doc-meta">
        <div><dt>{{ __('Receipt no.') }}</dt><dd>{{ $receiptNo }}</dd></div>
        <div><dt>{{ __('Date paid') }}</dt><dd>{{ $paidAt->format('d M Y') }}</dd></div>
        <div><dt>{{ __('For invoice') }}</dt><dd>{{ $invoice->invoice_no }}</dd></div>
    </dl>
@endsection

@section('body')
    <section class="doc-receipt-hero">
        <span class="doc-receipt-hero__icon"><span class="iconify" data-icon="solar:check-circle-bold"></span></span>
        <div>
            <p>{{ __('Received with thanks from :name', ['name' => trim(($tenant->first_name ?? '') . ' ' . ($tenant->last_name ?? ''))]) }}</p>
            <strong class="doc-receipt-hero__amount">{{ cxMoney($paidAmount) }}</strong>
        </div>
    </section>

    <dl class="doc-kv">
        <div><dt>{{ __('Payment for') }}</dt><dd>{{ $invoice->month }} {{ $issued->format('Y') }} · {{ $tenant->property_name ?? '' }}@if (!empty($tenant->unit_name)), {{ $tenant->unit_name }}@endif</dd></div>
        <div><dt>{{ __('Method') }}</dt><dd>{{ $order->gateway_title ?? __('Not recorded') }}</dd></div>
        @if ($order && $order->transaction_id && !str_starts_with($order->transaction_id, 'RR'))
            <div><dt>{{ __('Transaction ref.') }}</dt><dd>{{ $order->transaction_id }}</dd></div>
        @endif
        @if ($order && $order->bank_name)
            <div><dt>{{ __('Bank') }}</dt><dd>{{ $order->bank_name }}</dd></div>
        @endif
        @if ($order && $order->deposit_by)
            <div><dt>{{ __('Deposited by') }}</dt><dd>{{ $order->deposit_by }}</dd></div>
        @endif
    </dl>

    <table class="doc-table">
        <thead><tr><th>{{ __('Item') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
        <tbody>
            @forelse ($items as $item)
                <tr><td><strong>{{ $item->type_name ?: __('Charge') }}</strong>@if ($item->description)<small>{{ $item->description }}</small>@endif</td><td class="num">{{ cxMoney($item->amount) }}</td></tr>
            @empty
                <tr><td>{{ $invoice->name }}</td><td class="num">{{ cxMoney($total) }}</td></tr>
            @endforelse
            @if ($late > 0)
                <tr><td>{{ __('Late fee') }}</td><td class="num">{{ cxMoney($late) }}</td></tr>
            @endif
        </tbody>
        <tfoot><tr><th>{{ __('Total received') }}</th><th class="num">{{ cxMoney($paidAmount) }}</th></tr></tfoot>
    </table>

    @if ($otherUnpaid->n > 0)
        <p class="doc-callout">
            <span class="iconify" data-icon="solar:info-circle-linear"></span>
            {{ trans_choice('Still outstanding on this tenancy: :amount across :n invoice.|Still outstanding on this tenancy: :amount across :n invoices.', $otherUnpaid->n, ['n' => $otherUnpaid->n, 'amount' => cxMoney($otherUnpaid->total)]) }}
        </p>
    @else
        <p class="doc-callout doc-callout--good"><span class="iconify" data-icon="solar:check-circle-linear"></span>{{ __('This account is fully paid up. Thank you.') }}</p>
    @endif
@endsection
