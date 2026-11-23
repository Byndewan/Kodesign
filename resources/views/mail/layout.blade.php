<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $settings->siteName() }}</title>
</head>
<body style="margin:0;padding:0;background:#f6f6f3;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#111113;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f6f3;padding:32px 16px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;">
                <tr>
                    <td style="padding:0 4px 20px;font-size:20px;font-weight:700;letter-spacing:-0.5px;">
                        {{ $settings->siteName() }}<span style="color:{{ $settings->brandColor() }};">.</span>
                    </td>
                </tr>
                <tr>
                    <td style="background:#ffffff;border:1px solid #e7e7e3;border-radius:16px;padding:28px;">
                        @yield('body')
                    </td>
                </tr>
                <tr>
                    <td style="padding:20px 4px 0;font-size:12px;color:#85858f;">
                        {{ $settings->copyright() }}
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
