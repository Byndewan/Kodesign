<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <title>@yield('title')</title>
    <style>
        @page { margin: 34px 40px 56px; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #1f2328; line-height: 1.45; }
        h1, h2, h3, p { margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }
        .muted { color: #6b7280; }
        .small { font-size: 8pt; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .brand { color: {{ $brand }}; }
        .header td { padding-bottom: 18px; }
        .logo { height: 34px; }
        .wordmark { font-size: 20pt; font-weight: bold; letter-spacing: -0.5px; }
        .doc-title { font-size: 18pt; font-weight: bold; letter-spacing: -0.3px; }
        .rule { height: 3px; background: {{ $brand }}; margin-bottom: 18px; }
        .meta td { padding: 1px 0; }
        .meta .label { color: #6b7280; width: 110px; }
        .party { width: 50%; padding-right: 16px; }
        .party-label { font-size: 7.5pt; text-transform: uppercase; letter-spacing: 0.8px; color: #6b7280; margin-bottom: 4px; font-weight: bold; }
        .items { margin-top: 18px; }
        .items th { background: #f3f4f6; font-size: 7.5pt; text-transform: uppercase; letter-spacing: 0.6px; color: #4b5563; padding: 7px 8px; text-align: left; border-bottom: 1px solid #e5e7eb; }
        .items td { padding: 8px; border-bottom: 1px solid #eef0f2; }
        .items .num { text-align: right; white-space: nowrap; }
        .totals { width: 46%; margin-left: 54%; margin-top: 12px; }
        .totals td { padding: 4px 8px; }
        .totals .grand td { border-top: 1.5px solid #1f2328; font-weight: bold; font-size: 11pt; padding-top: 7px; }
        .totals .due td { background: #f3f4f6; font-weight: bold; }
        .box { border: 1px solid #e5e7eb; border-radius: 6px; padding: 10px 12px; margin-top: 18px; }
        .box-title { font-weight: bold; margin-bottom: 4px; }
        .accounts td { padding: 4px 10px 4px 0; }
        .qris { width: 110px; height: 110px; }
        .stamp { position: absolute; top: 230px; right: 40px; border: 3px solid; padding: 6px 16px; font-size: 20pt; font-weight: bold; letter-spacing: 2px; transform: rotate(-12deg); opacity: 0.22; }
        .stamp-paid, .stamp-accepted { color: #059669; border-color: #059669; }
        .stamp-void, .stamp-declined { color: #dc2626; border-color: #dc2626; }
        .stamp-draft, .stamp-expired { color: #6b7280; border-color: #6b7280; }
        .sign { margin-top: 28px; width: 220px; margin-left: auto; text-align: center; }
        .sign-space { height: 48px; }
        .pre { white-space: pre-line; }
        footer { position: fixed; bottom: -36px; left: 0; right: 0; font-size: 7.5pt; color: #9ca3af; text-align: center; }
    </style>
</head>
<body>
    <footer>{{ __('billing.page_footer', ['company' => $company['name']]) }}</footer>

    <table class="header">
        <tr>
            <td style="width: 55%">
                @if ($logo)
                    <img src="{{ $logo }}" class="logo" alt="">
                @else
                    <span class="wordmark">{{ $company['name'] }}<span class="brand">.</span></span>
                @endif
                <p class="small muted" style="margin-top: 6px">
                    @if ($company['address']){!! nl2br(e($company['address'])) !!}<br>@endif
                    {{ collect([$company['phone'], $company['email']])->filter()->implode(' · ') }}
                    @if ($company['npwp'])<br>{{ __('billing.npwp') }}: {{ $company['npwp'] }}@endif
                </p>
            </td>
            <td class="right">
                <p class="doc-title">@yield('doc-title')</p>
                <p class="muted" style="margin-top: 2px">@yield('doc-number')</p>
            </td>
        </tr>
    </table>
    <div class="rule"></div>

    @yield('content')
</body>
</html>
