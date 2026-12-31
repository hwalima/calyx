@php
    $isTenantView = $forTenant ?? (auth()->check() && (int) auth()->user()->role === USER_ROLE_TENANT);
    $tenantName = trim(($tenant->first_name ?? '') . ' ' . ($tenant->last_name ?? ''));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Invoice') }} {{ $invoice->invoice_no }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f3f4f8; color: #25283d; font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; line-height: 1.35; }
        .cx-invoice-actions {
            display: flex; justify-content: space-between; align-items: center; gap: 8px;
            max-width: 860px; margin: 18px auto 10px; padding: 10px 12px;
            background: #17133f; border-radius: 10px;
        }
        .cx-invoice-actions form { display: inline; margin: 0; }
        .cx-invoice-action {
            display: inline-block; margin-right: 5px; padding: 8px 12px;
            border: 1px solid rgba(255,255,255,.22); border-radius: 8px;
            background: transparent; color: #fff; font: inherit; font-weight: 700;
            text-decoration: none; cursor: pointer;
        }
        .cx-invoice-action--gold { background: #f2a516; border-color: #f2a516; color: #17133f; }
        .cx-invoice-page {
            width: 860px; min-height: 1122px; margin: 0 auto 24px; padding: 38px 42px 26px;
            background: #fff; border-radius: 12px; box-shadow: 0 10px 30px rgba(21,18,59,.10);
        }
        .cx-invoice-header {
            width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 0;
            background: #17133f; border-top: 4px solid #f2a516; border-radius: 9px;
            color: #fff;
        }
        .cx-invoice-header td { padding: 14px 16px; vertical-align: middle; }
        .cx-invoice-brand { width: 58%; }
        .cx-invoice-logo {
            width: 82px; height: 38px; padding: 4px; margin-bottom: 5px;
            background: #fff; border-radius: 6px; object-fit: contain;
        }
        .cx-invoice-company { display: block; font-size: 13px; font-weight: 800; }
        .cx-invoice-contact { display: block; margin-top: 2px; color: #d8d6e8; font-size: 9.5px; }
        .cx-invoice-meta { width: 42%; text-align: right; }
        .cx-invoice-meta h1 { margin: 0 0 7px; color: #fff; font-size: 27px; line-height: 1; }
        .cx-invoice-document-title {
            display: block; margin-top: 6px; color: #fff; font-size: 18px; font-weight: 800;
        }
        .cx-invoice-document-meta {
            display: block; margin-top: 2px; color: #d8d6e8; font-size: 8.5px;
        }
        .cx-invoice-meta dl { margin: 0; }
        .cx-invoice-meta dl div { margin: 2px 0; }
        .cx-invoice-meta dt, .cx-invoice-meta dd { display: inline; margin: 0; font-size: 9.5px; }
        .cx-invoice-meta dt { color: #c9c7e3; }
        .cx-invoice-meta dd { margin-left: 7px; color: #fff; font-weight: 700; }

        .cx-invoice-status {
            margin: 15px 0 12px; padding: 8px 10px;
            border: 1px solid #eee8dc; border-radius: 8px; background: #fffaf1;
            color: #8a5a00; font-size: 10.5px;
        }
        .cx-invoice-status strong { margin-right: 8px; padding: 4px 8px; border-radius: 999px; background: #fbe7e5; color: #b8322a; }
        .cx-invoice-status--paid { border-color: #d9eddf; background: #edf8f1; color: #1e7a4e; }
        .cx-invoice-status--paid strong { background: #dcefe4; color: #1e7a4e; }

        .cx-invoice-parties {
            width: 100%; table-layout: fixed; margin: 0 0 12px; border-collapse: separate; border-spacing: 8px 0;
        }
        .cx-invoice-parties td {
            width: 33.333%; padding: 9px 10px; vertical-align: top;
            border: 1px solid #e5e7ef; border-radius: 8px; background: #fafbfd;
        }
        .cx-invoice-parties h2 { margin: 0 0 4px; color: #777b8d; font-size: 8.5px; letter-spacing: .08em; text-transform: uppercase; }
        .cx-invoice-parties strong { display: block; margin-bottom: 2px; color: #17133f; font-size: 11.5px; }
        .cx-invoice-parties span { display: block; color: #62677a; font-size: 9.5px; }

        .cx-invoice-items { width: 100%; table-layout: fixed; border-collapse: collapse; margin-top: 5px; }
        .cx-invoice-items th {
            padding: 7px 8px; border-top: 1px solid #c9ccd9; border-bottom: 1px solid #c9ccd9;
            background: #f7f7fb; color: #777b8d; font-size: 8.5px;
            letter-spacing: .06em; text-transform: uppercase; text-align: left;
        }
        .cx-invoice-items th:last-child, .cx-invoice-items td:last-child { text-align: right; }
        .cx-invoice-items td { padding: 8px; border-bottom: 1px solid #e8e9ef; vertical-align: top; }
        .cx-invoice-items td strong { color: #17133f; }
        .cx-invoice-items td small { display: block; margin-top: 2px; color: #777b8d; }

        .cx-invoice-summary { width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 12px 0; margin: 10px 0 0; }
        .cx-invoice-summary td { vertical-align: top; }
        .cx-invoice-summary-note { width: 58%; color: #62677a; font-size: 9.5px; }
        .cx-invoice-statement-note {
            margin-bottom: 7px; padding: 6px 8px; border-left: 3px solid #f2a516;
            border-radius: 0 7px 7px 0; background: #fafafd;
        }
        .cx-invoice-totals { width: 42%; }
        .cx-invoice-totals table { width: 100%; table-layout: fixed; border-collapse: collapse; }
        .cx-invoice-totals td { padding: 4px 7px; border: 0; }
        .cx-invoice-totals td:last-child { text-align: right; font-weight: 700; }
        .cx-invoice-total-row td { border-top: 1px solid #c9ccd9; padding-top: 6px; }
        .cx-invoice-due-row td {
            padding: 8px 7px; border: 0; border-radius: 7px;
            background: #17133f; color: #fff; font-size: 12px;
        }

        .cx-invoice-signoff { width: 220px; margin: 12px 0 0 auto; text-align: left; }
        .cx-invoice-signature-line { height: 38px; border-bottom: 1px solid #17133f; }
        .cx-invoice-signature-line img { max-width: 170px; max-height: 42px; object-fit: contain; }
        .cx-invoice-signoff strong, .cx-invoice-signoff span { display: block; margin-top: 3px; font-size: 9px; }
        .cx-invoice-signoff strong { color: #17133f; }
        .cx-invoice-signoff span { color: #62677a; }

        .cx-invoice-footer {
            width: 100%; table-layout: fixed; margin-top: 10px; padding: 8px 10px;
            border: 0; border-top: 3px solid #f2a516; border-radius: 7px;
            background: #17133f; color: #fff;
        }
        .cx-invoice-footer td { padding: 0; vertical-align: middle; }
        .cx-invoice-footer-right { text-align: right; color: #d8d6e8; font-size: 8.5px; }
        .cx-invoice-footer strong { display: block; font-size: 9.5px; }
        .cx-invoice-footer span { display: block; margin-top: 1px; color: #d8d6e8; font-size: 8.5px; }

        @media screen and (max-width: 900px) {
            .cx-invoice-page { width: calc(100vw - 24px); min-height: 0; padding: 24px 18px; }
        }
        @page { size: A4; margin: 0; }
        @media print {
            body { background: #fff; }
            .cx-invoice-actions { display: none !important; }
            .cx-invoice-page {
                width: 130mm; min-height: 297mm; margin: 0 auto; padding: 5mm 5mm 4mm;
                border-radius: 0; box-shadow: none;
                -webkit-print-color-adjust: exact; print-color-adjust: exact;
            }
            .cx-invoice-header { table-layout: fixed; }
            .cx-invoice-brand { width: 65%; }
            .cx-invoice-meta { width: 35%; }
            .cx-invoice-meta h1 { display: none; }
            .cx-invoice-meta dt, .cx-invoice-meta dd { font-size: 7px; white-space: nowrap; }
            .cx-invoice-meta dd { margin-left: 3px; }
            .cx-invoice-meta { display: none; }
            .cx-invoice-document-title { margin-top: 4px; font-size: 14px; }
            .cx-invoice-document-meta { font-size: 7.5px; }
            .cx-invoice-summary { table-layout: fixed; border-spacing: 8px 0; }
            .cx-invoice-summary-note { width: 52%; }
            .cx-invoice-totals { width: 48%; }
            .cx-invoice-totals table { table-layout: fixed; }
            .cx-invoice-totals { font-size: 7.5px; }
            .cx-invoice-totals td:first-child { width: 58%; }
            .cx-invoice-totals td:last-child { width: 42%; }
            .cx-invoice-footer td:first-child { width: 100%; }
            .cx-invoice-footer-right { display: none; }
            .cx-invoice-signoff { margin-left: 0; margin-right: auto; }
            .cx-invoice-header, .cx-invoice-status, .cx-invoice-parties,
            .cx-invoice-items, .cx-invoice-summary, .cx-invoice-footer {
                break-inside: avoid;
            }
        }
    </style>
</head>
<body>
    @if (!$isTenantView)
        <nav class="cx-invoice-actions">
            <a class="cx-invoice-action" href="{{ $backUrl }}">&#8592; {{ __('Back') }}</a>
            <div>
                @if ($receiptUrl)
                    <a class="cx-invoice-action" href="{{ $receiptUrl }}">{{ __('Receipt') }}</a>
                @endif
                @if (!$isTenantView)
                    <a class="cx-invoice-action" href="{{ $statementUrl }}">{{ __('Statement') }}</a>
                @endif
                @if (!$emailSent)
                    <form method="post" action="{{ route('owner.invoice.email', $invoice->id) }}">
                        @csrf
                        <button type="submit" class="cx-invoice-action">{{ __('Email tenant') }}</button>
                    </form>
                @endif
                <button type="button" class="cx-invoice-action cx-invoice-action--gold" onclick="window.print()">{{ __('Print or save as PDF') }}</button>
            </div>
        </nav>
    @endif

    <main class="cx-invoice-page">
        <table class="cx-invoice-header">
            <tr>
                <td class="cx-invoice-brand">
                    <img class="cx-invoice-logo" src="{{ $owner->logo }}" alt="{{ $owner->name }}">
                    <span class="cx-invoice-company">{{ $owner->name }}</span>
                    @if ($owner->contact)<span class="cx-invoice-contact">{{ $owner->contact }}</span>@endif
                    <span class="cx-invoice-document-title">{{ __('Invoice') }} {{ $invoice->invoice_no }}</span>
                    <span class="cx-invoice-document-meta">{{ __('Issued') }} {{ $issued->format('d M Y') }} · {{ __('Due') }} {{ $invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date)->format('d M Y') : '—' }} · {{ __('Period') }} {{ $invoice->month }} {{ $issued->format('Y') }}</span>
                </td>
                <td class="cx-invoice-meta">
                    <dl>
                        <div><dt>{{ __('Number') }}</dt><dd>{{ $invoice->invoice_no }}</dd></div>
                        <div><dt>{{ __('Issued') }}</dt><dd>{{ $issued->format('d M Y') }}</dd></div>
                        <div><dt>{{ __('Due') }}</dt><dd>{{ $invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date)->format('d M Y') : '—' }}</dd></div>
                        <div><dt>{{ __('Period') }}</dt><dd>{{ $invoice->month }} {{ $issued->format('Y') }}</dd></div>
                    </dl>
                </td>
            </tr>
        </table>

        <div class="cx-invoice-status {{ $paid ? 'cx-invoice-status--paid' : '' }}">
            @if ($paid)
                <strong>{{ __('Paid') }}</strong>
                {{ __('Paid in full on :d', ['d' => $paidAt->format('d M Y')]) }}
                @if ($order && $order->gateway_title) · {{ $order->gateway_title }}@endif
            @elseif ($overdueDays > 0)
                <strong>{{ __('Overdue') }}</strong>
                {{ trans_choice('Payment is :n day late.|Payment is :n days late.', $overdueDays, ['n' => $overdueDays]) }}
            @else
                <strong>{{ __('Awaiting payment') }}</strong>
                {{ __('Please complete payment by the due date.') }}
            @endif
        </div>

        <table class="cx-invoice-parties">
            <tr>
                <td>
                    <h2>{{ __('Billed to') }}</h2>
                    <strong>{{ $tenantName }}</strong>
                    @if (!empty($tenant->email))<span>{{ $tenant->email }}</span>@endif
                    @if (!empty($tenant->contact_number))<span>{{ $tenant->contact_number }}</span>@endif
                </td>
                <td>
                    <h2>{{ __('Property') }}</h2>
                    <strong>{{ $tenant->property_name ?? '—' }}</strong>
                    @if (!empty($tenant->unit_name))<span>{{ $tenant->unit_name }}</span>@endif
                    @if (!empty($tenant->property_address))<span>{{ $tenant->property_address }}</span>@endif
                </td>
                <td>
                    <h2>{{ __('Pay to') }}</h2>
                    <strong>{{ $owner->name }}</strong>
                    @if ($owner->address)<span>{{ $owner->address }}</span>@endif
                    @if ($owner->contact)<span>{{ $owner->contact }}</span>@endif
                </td>
            </tr>
        </table>

        <table class="cx-invoice-items">
            <thead>
                <tr><th>{{ __('Description') }}</th><th>{{ __('Amount') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($items as $item)
                    <tr>
                        <td><strong>{{ $item->type_name ?: __('Charge') }}</strong>@if ($item->description)<small>{{ $item->description }}</small>@endif</td>
                        <td>{{ cxMoney($item->amount) }}</td>
                    </tr>
                @empty
                    <tr><td>{{ $invoice->name }}</td><td>{{ cxMoney($invoice->amount) }}</td></tr>
                @endforelse
            </tbody>
        </table>

        <table class="cx-invoice-summary">
            <tr>
                <td class="cx-invoice-totals">
                    <table>
                        @if ($late > 0)
                            <tr><td>{{ __('Rent and charges') }}</td><td>{{ cxMoney($subtotal) }}</td></tr>
                            <tr><td>{{ __('Late fee') }}</td><td>{{ cxMoney($late) }}</td></tr>
                        @endif
                        <tr class="cx-invoice-total-row"><td><strong>{{ __('Total') }}</strong></td><td><strong>{{ cxMoney($total) }}</strong></td></tr>
                        @if ($paid)
                            <tr><td>{{ __('Paid') }}</td><td>− {{ cxMoney($paidAmount) }}</td></tr>
                            <tr class="cx-invoice-due-row"><td><strong>{{ __('Balance due') }}</strong></td><td><strong>{{ cxMoney(max($total - $paidAmount, 0)) }}</strong></td></tr>
                        @else
                            <tr class="cx-invoice-due-row"><td><strong>{{ __('Amount due') }}</strong></td><td><strong>{{ cxMoney($total) }}</strong></td></tr>
                        @endif
                    </table>
                </td>
                <td class="cx-invoice-summary-note">
                    @if ($isTenantView)
                        <div class="cx-invoice-statement-note">{{ __('A full account statement can be provided upon request.') }}</div>
                    @endif
                    <div>{{ __('Please use :ref as your payment reference.', ['ref' => $invoice->invoice_no]) }}</div>
                </td>
            </tr>
        </table>

        <div class="cx-invoice-signoff">
            <div class="cx-invoice-signature-line">
                @if ($owner->signature)<img src="{{ $owner->signature }}" alt="{{ __('Signature') }}">@endif
            </div>
            <strong>{{ __('Issued by') }} {{ $owner->signatory ?: $owner->name }}</strong>
            @if ($owner->signatory_title)<span>{{ $owner->signatory_title }}</span>@endif
            @if ($issued)<span>{{ __('Signed on :date', ['date' => $issued->format('j F Y')]) }}</span>@endif
        </div>

        <table class="cx-invoice-footer">
            <tr>
                <td>
                    <strong>{{ $owner->name }}</strong>
                    @php
                        $footerDetails = array_filter([$owner->address, $owner->contact, $owner->email]);
                    @endphp
                    @if ($footerDetails)<span>{{ implode(' · ', $footerDetails) }}</span>@endif
                </td>
                <td class="cx-invoice-footer-right">
                    {{ __('Generated :d', ['d' => now()->format('d M Y H:i')]) }}
                </td>
            </tr>
        </table>
    </main>
</body>
</html>
