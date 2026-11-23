@extends('mail.layout')

@section('body')
    <p style="margin:0;font-size:17px;font-weight:600;">Chat baru dari {{ $conversation->name }}</p>
    <p style="margin:6px 0 0;font-size:14px;color:#55555e;">{{ $conversation->email }} · {{ strtoupper($conversation->locale) }}</p>

    @include('mail.chat._bubble')

    <a href="{{ $url }}" style="display:inline-block;background:#111113;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;padding:12px 20px;border-radius:999px;">Balas di admin</a>
    <p style="margin:20px 0 0;font-size:12px;color:#85858f;">Email ini dikirim karena tidak ada admin yang online saat pesan masuk.</p>
@endsection
