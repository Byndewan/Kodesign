@extends('mail.layout')

@section('body')
    <p style="margin:0;font-size:17px;font-weight:600;">{{ __('chat.mail.greeting', ['name' => $conversation->name]) }}</p>
    <p style="margin:6px 0 0;font-size:15px;color:#55555e;">{{ __('chat.mail.intro', ['site' => $settings->siteName()]) }}</p>

    @include('mail.chat._bubble')

    <a href="{{ $url }}" style="display:inline-block;background:{{ $settings->brandColor() }};color:{{ $settings->brandForeground() }};text-decoration:none;font-size:14px;font-weight:600;padding:12px 20px;border-radius:999px;">{{ __('chat.mail.cta') }}</a>
    <p style="margin:20px 0 0;font-size:12px;color:#85858f;">{{ __('chat.mail.footer') }}</p>
@endsection
