@extends('common.documents.layout')

@section('title', __('Invoice') . ' ' . $invoice->invoice_no)
@section('heading', __('Invoice'))

@section('toolbar')
    @if ($receiptUrl)
        <a class="doc-tb-btn" href="{{ $receiptUrl }}"><span class="iconify" data-icon="solar:bill-check-linear"></span>{{ __('Receipt') }}</a>
    @endif
    <a class="doc-tb-btn" href="{{ $statementUrl }}"><span class="iconify" data-icon="solar:document-text-linear"></span>{{ __('Statement') }}</a>
    @if ($payUrl)
        <a class="doc-tb-btn doc-tb-btn--accent" href="{{ $payUrl }}"><span class="iconify" data-icon="solar:card-send-linear"></span>{{ __('Pay now') }}</a>
    @endif
@endsection

@section('meta')
    <dl class="doc-meta">
        <div><dt>{{ __('Number') }}</dt><dd>{{ $invoice->invoice_no }}</dd></div>
        <div><dt>{{ __('Issued') }}</dt><dd>{{ $issued->format('d M Y') }}</dd></div>
        <div><dt>{{ __('Due') }}</dt><dd>{{ $invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date)->format('d M Y') : '—' }}</dd></div>
        <div><dt>{{ __('Period') }}</dt><dd>{{ $invoice->month }} {{ $issued->format('Y') }}</dd></div>
    </dl>
@endsection

@section('body')
    <div class="doc-status">
        @if ($paid)
            <span class="doc-badge doc-badge--good"><span class="iconify" data-icon="solar:check-circle-bold"></span>{{ __('Paid') }}</span>
            <span>{{ __('Paid in full on :d', ['d' => $paidAt->format('d M Y')]) }}@if ($order && $order->gateway_title) · {{ $order->gateway_title }}@endif</span>
        @elseif ($overdueDays > 0)
            <span class="doc-badge doc-badge--critical"><span class="iconify" data-icon="solar:danger-triangle-bold"></span>{{ __('Overdue') }}</span>
            <span>{{ trans_choice('Payment is :n day late.|Payment is :n days late.', $overdueDays, ['n' => $overdueDays]) }}</span>
        @else
            <span class="doc-badge doc-badge--warning"><span class="iconify" data-icon="solar:clock-circle-bold"></span>{{ __('Awaiting payment') }}</span>
        @endif
    </div>

    <section class="doc-parties">
        <div>
            <h2>{{ __('Billed to') }}</h2>
            <strong>{{ trim(($tenant->first_name ?? '') . ' ' . ($tenant->last_name ?? '')) }}</strong>
            @if (!empty($tenant->email))<span>{{ $tenant->email }}</span>@endif
            @if (!empty($tenant->contact_number))<span>{{ $tenant->contact_number }}</span>@endif
        </div>
        <div>
            <h2>{{ __('Property') }}</h2>
            <strong>{{ $tenant->property_name ?? '—' }}</strong>
            @if (!empty($tenant->unit_name))<span>{{ $tenant->unit_name }}</span>@endif
            @if (!empty($tenant->property_address))<span>{{ $tenant->property_address }}</span>@endif
        </div>
        <div>
            <h2>{{ __('Pay to') }}</h2>
            <strong>{{ $owner->name }}</strong>
            @if ($owner->address)<span>{{ $owner->address }}</span>@endif
            @if ($owner->contact)<span>{{ $owner->contact }}</span>@endif
        </div>
    </section>

    <table class="doc-table">
        <thead>
            <tr><th>{{ __('Description') }}</th><th class="num">{{ __('Amount') }}</th><th class="num">{{ __('Tax') }}</th><th class="num">{{ __('Total') }}</th></tr>
        </thead>
        <tbody>
            @forelse ($items as $item)
                <tr>
                    <td><strong>{{ $item->type_name ?: __('Charge') }}</strong>@if ($item->description)<small>{{ $item->description }}</small>@endif</td>
                    <td class="num">{{ cxMoney($item->amount) }}</td>
                    <td class="num">{{ cxMoney($item->tax_amount) }}</td>
                    <td class="num">{{ cxMoney($item->amount + $item->tax_amount) }}</td>
                </tr>
            @empty
                <tr><td>{{ $invoice->name }}</td><td class="num">{{ cxMoney($invoice->amount) }}</td><td class="num">{{ cxMoney($invoice->tax_amount) }}</td><td class="num">{{ cxMoney($invoice->amount + $invoice->tax_amount) }}</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="doc-summary">
        <div class="doc-summary__note">
            @if (!$paid && $otherUnpaid->n > 0)
                <p class="doc-callout">
                    <span class="iconify" data-icon="solar:info-circle-linear"></span>
                    {{ trans_choice(':n other invoice is unpaid (:amount). Your statement shows the full balance.|:n other invoices are unpaid (:amount). Your statement shows the full balance.', $otherUnpaid->n, ['n' => $otherUnpaid->n, 'amount' => cxMoney($otherUnpaid->total)]) }}
                </p>
            @endif
            <p>{{ __('Please use :ref as your payment reference.', ['ref' => $invoice->invoice_no]) }}</p>
        </div>
        <dl class="doc-totals">
            <div><dt>{{ __('Subtotal') }}</dt><dd>{{ cxMoney($subtotal) }}</dd></div>
            @if ($tax > 0)<div><dt>{{ __('Tax') }}</dt><dd>{{ cxMoney($tax) }}</dd></div>@endif
            @if ($late > 0)<div><dt>{{ __('Late fee') }}</dt><dd>{{ cxMoney($late) }}</dd></div>@endif
            <div class="doc-totals__grand"><dt>{{ __('Total') }}</dt><dd>{{ cxMoney($total) }}</dd></div>
            @if ($paid)
                <div><dt>{{ __('Paid') }}</dt><dd>− {{ cxMoney($paidAmount) }}</dd></div>
                <div class="doc-totals__due"><dt>{{ __('Balance due') }}</dt><dd>{{ cxMoney(max($total - $paidAmount, 0)) }}</dd></div>
            @else
                <div class="doc-totals__due"><dt>{{ __('Amount due') }}</dt><dd>{{ cxMoney($total) }}</dd></div>
            @endif
        </dl>
    </div>
@endsection
