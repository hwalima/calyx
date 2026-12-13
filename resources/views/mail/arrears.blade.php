{{-- Body of the arrears email (wrapped by mail.customize). Inline styles only: email clients ignore stylesheets. --}}
<div style="font-family: Helvetica, Arial, sans-serif; color: #1c2230; text-align: left; font-size: 15px; line-height: 1.5;">
    <p style="margin: 0 0 16px;">{{ __('Hello :name,', ['name' => $name]) }}</p>
    <p style="margin: 0 0 16px;">{{ __('Our records show the following rent is overdue:') }}</p>
    <table cellpadding="0" cellspacing="0" width="100%" style="border-collapse: collapse; font-size: 14px; margin-bottom: 16px;">
        <tr>
            <th align="left" style="padding: 8px 6px; border-bottom: 2px solid #1f2a5c;">{{ __('Invoice') }}</th>
            <th align="left" style="padding: 8px 6px; border-bottom: 2px solid #1f2a5c;">{{ __('Period') }}</th>
            <th align="left" style="padding: 8px 6px; border-bottom: 2px solid #1f2a5c;">{{ __('Was due') }}</th>
            <th align="right" style="padding: 8px 6px; border-bottom: 2px solid #1f2a5c;">{{ __('Amount') }}</th>
        </tr>
        @foreach ($invoices as $inv)
            <tr>
                <td style="padding: 7px 6px; border-bottom: 1px solid #e3e6ee;">{{ $inv->invoice_no }}</td>
                <td style="padding: 7px 6px; border-bottom: 1px solid #e3e6ee;">{{ $inv->month }} {{ \Carbon\Carbon::parse($inv->created_at)->format('Y') }}</td>
                <td style="padding: 7px 6px; border-bottom: 1px solid #e3e6ee;">{{ \Carbon\Carbon::parse($inv->due_date)->format('d M Y') }}</td>
                <td align="right" style="padding: 7px 6px; border-bottom: 1px solid #e3e6ee; white-space: nowrap;">{{ cxMoney($inv->total) }}</td>
            </tr>
        @endforeach
        <tr>
            <td colspan="3" style="padding: 10px 6px; font-weight: bold;">{{ __('Total overdue') }}</td>
            <td align="right" style="padding: 10px 6px; font-weight: bold; white-space: nowrap;">{{ cxMoney($total) }}</td>
        </tr>
    </table>
    <p style="margin: 0 0 20px;">{{ __('Please pay as soon as you can. If you have already paid, or think something here is wrong, reply to this email and we will check it.') }}</p>
    <p style="margin: 0 0 24px;">
        <a href="{{ $statementUrl }}" style="display: inline-block; background: #1f2a5c; color: #ffffff; padding: 11px 20px; border-radius: 8px; text-decoration: none; font-weight: bold;">{{ __('View my statement') }}</a>
    </p>
    <p style="margin: 0; color: #5b6275; font-size: 13px;">{{ $appName }}</p>
</div>
