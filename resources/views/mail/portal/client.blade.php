@extends('mail.layout')

@section('body')
    <p style="margin:0;font-size:17px;font-weight:600;">{{ __('portal.mail.greeting', $params) }}</p>
    <p style="margin:10px 0 0;font-size:15px;line-height:1.6;color:#55555e;">{{ __("portal.mail.{$type}.intro", $params) }}</p>

    @if ($body)
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0;">
            <tr>
                <td style="background:#f6f6f3;border-radius:12px;padding:16px 18px;font-size:15px;line-height:1.6;color:#111113;">{!! nl2br(e($body)) !!}</td>
            </tr>
        </table>
    @else
        <div style="height:20px;"></div>
    @endif

    <a href="{{ $actionUrl }}" style="display:inline-block;background:{{ $settings->brandColor() }};color:{{ $settings->brandForeground() }};text-decoration:none;font-size:14px;font-weight:600;padding:12px 22px;border-radius:999px;">{{ __("portal.mail.{$type}.cta", $params) }}</a>

    @if (\Illuminate\Support\Facades\Lang::has("portal.mail.{$type}.note"))
        <p style="margin:18px 0 0;font-size:13px;line-height:1.6;color:#85858f;">{{ __("portal.mail.{$type}.note", $params) }}</p>
    @endif
    <p style="margin:18px 0 0;font-size:12px;color:#85858f;">{{ __('portal.mail.footer', ['site' => $settings->siteName()]) }}</p>
@endsection
