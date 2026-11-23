@extends('mail.layout')

@section('body')
    <p style="margin:0;font-size:17px;font-weight:600;">{{ $title }}</p>
    <p style="margin:8px 0 0;font-size:15px;line-height:1.6;color:#55555e;">{{ $intro }}</p>

    @if ($body)
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0;">
            <tr>
                <td style="background:#f6f6f3;border-radius:12px;padding:16px 18px;font-size:15px;line-height:1.6;color:#111113;">{!! nl2br(e($body)) !!}</td>
            </tr>
        </table>
    @else
        <div style="height:20px;"></div>
    @endif

    <a href="{{ $actionUrl }}" style="display:inline-block;background:#111113;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;padding:12px 22px;border-radius:999px;">Buka di back-office</a>
@endsection
