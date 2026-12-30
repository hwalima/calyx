<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ $content['subject'] }}</title>
</head>
<body style="margin:0;padding:24px;background:#f4f6f8;font-family:Arial,sans-serif;color:#24324a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;background:#fff;border-radius:8px;">
                    <tr>
                        <td style="padding:28px;border-bottom:1px solid #e5e9ef;">
                            <strong style="font-size:18px;">{{ $content['documentName'] }}</strong>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;line-height:1.6;">
                            <p>{{ $content['message'] }}</p>
                            @if (!empty($content['documentUrl']))
                                <p>
                                    <a href="{{ $content['documentUrl'] }}"
                                       style="display:inline-block;padding:12px 18px;background:#2453d4;color:#fff;text-decoration:none;border-radius:5px;">
                                        {{ __('View document') }}
                                    </a>
                                </p>
                            @endif
                            @if (!empty($content['filename']))
                                <p style="font-size:13px;color:#667085;">
                                    {{ __('The document is also attached for printing or saving.') }}
                                </p>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
