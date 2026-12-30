<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ $content['subject'] }}</title>
</head>
<body style="margin:0;padding:32px 12px;background:#f3f5f9;font-family:Arial,sans-serif;color:#25283d;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0"
                       style="width:100%;max-width:600px;border-collapse:collapse;background:#fff;border-radius:14px;overflow:hidden;border:1px solid #e5e7ef;">
                    <tr>
                        <td style="padding:24px 32px;background:#17133f;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
                                <tr>
                                    <td>
                                        <img src="{{ getSettingImage('app_logo') }}" alt="{{ getOption('app_name') }}"
                                             style="display:block;max-width:140px;max-height:52px;border:0;">
                                    </td>
                                    <td align="right" style="color:#fff;font-size:13px;">
                                        {{ getOption('app_name') }}
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:36px 32px 28px;">
                            <p style="margin:0 0 8px;color:#6d7185;font-size:13px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;">
                                {{ __('Invoice') }}
                            </p>
                            <h1 style="margin:0 0 18px;font-size:26px;line-height:1.25;color:#17133f;">
                                {{ $content['title'] }}
                            </h1>
                            <div style="margin:0 0 24px;font-size:16px;line-height:1.65;color:#42465b;">
                                {!! $content['message'] !!}
                            </div>

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                                   style="border-collapse:collapse;border:1px solid #ececf3;border-radius:10px;overflow:hidden;">
                                <tr>
                                    <td style="padding:13px 16px;border-bottom:1px solid #ececf3;color:#6d7185;">{{ __('Invoice no') }}</td>
                                    <td align="right" style="padding:13px 16px;border-bottom:1px solid #ececf3;font-weight:700;color:#17133f;">{{ $content['invoiceNo'] }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:13px 16px;border-bottom:1px solid #ececf3;color:#6d7185;">{{ __('Amount') }}</td>
                                    <td align="right" style="padding:13px 16px;border-bottom:1px solid #ececf3;font-size:18px;font-weight:800;color:#17133f;">{{ currencyPrice($content['amount']) }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:13px 16px;border-bottom:1px solid #ececf3;color:#6d7185;">{{ __('Due date') }}</td>
                                    <td align="right" style="padding:13px 16px;border-bottom:1px solid #ececf3;font-weight:700;color:#17133f;">{{ $content['dueDate'] }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:13px 16px;color:#6d7185;">{{ __('Status') }}</td>
                                    <td align="right" style="padding:13px 16px;font-weight:700;color:#8a5a00;">{{ Str::ucfirst($content['status']) }}</td>
                                </tr>
                            </table>

                            @if (!empty($content['pdfFilename']))
                                <div style="margin-top:18px;padding:14px 16px;border-radius:8px;background:#f7f7fb;border:1px solid #ececf3;">
                                    <p style="margin:0;font-size:13px;color:#62677a;">
                                        <strong style="color:#17133f;">{{ __('PDF attached') }}</strong>
                                        &nbsp;·&nbsp;{{ $content['pdfFilename'] }}
                                    </p>
                                </div>
                            @endif

                            <p style="margin:24px 0 0;">
                                <a href="{{ route('login') }}"
                                   style="display:inline-block;padding:13px 20px;background:#f2a516;color:#17133f;text-decoration:none;border-radius:8px;font-size:15px;font-weight:700;">
                                    {{ __('View account') }}
                                </a>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:18px 32px;background:#fafafe;border-top:1px solid #ececf3;font-size:12px;color:#7b7f91;text-align:center;">
                            {{ getOption('app_name') }}
                            @if (getOption('app_contact_number'))
                                &nbsp;·&nbsp;{{ getOption('app_contact_number') }}
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
