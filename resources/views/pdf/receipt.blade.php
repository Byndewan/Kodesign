@php
    $fmt = fn ($amount) => \App\Support\Money::format($amount, $locale);
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->locale($locale)->translatedFormat('j F Y') : '—';
    $client = $payment->client;
@endphp
@extends('pdf.layout')

@section('title', __('billing.receipt').' '.$payment->number)
@section('doc-title', __('billing.receipt'))
@section('doc-number', $payment->number)

@section('content')
    <table class="meta" style="margin-top: 6px">
        <tr><td class="label" style="width: 150px">{{ __('billing.receipt_from') }}</td><td class="bold">{{ $client->company ? $client->company.' ('.$client->name.')' : $client->name }}</td></tr>
        <tr><td class="label">{{ __('billing.receipt_words') }}</td><td><em>{{ \App\Support\Money::words($payment->settledAmount(), $locale) }}</em></td></tr>
        <tr><td class="label">{{ __('billing.receipt_for') }}</td><td>{{ __('billing.receipt_for_text', ['number' => $invoice->displayNumber(), 'title' => $invoice->title]) }}</td></tr>
        <tr><td class="label">{{ __('billing.receipt_date') }}</td><td>{{ $date($payment->paid_at) }}</td></tr>
        <tr><td class="label">{{ __('billing.receipt_method') }}</td><td>{{ __('billing.method.'.$payment->method->value) }}{{ $payment->account ? ' — '.$payment->account->label() : '' }}</td></tr>
        @if ($payment->reference)
            <tr><td class="label">{{ __('billing.receipt_reference') }}</td><td>{{ $payment->reference }}</td></tr>
        @endif
    </table>

    <table class="totals" style="margin-top: 22px">
        <tr><td>{{ __('billing.receipt_cash') }}</td><td class="right">{{ $fmt($payment->amount) }}</td></tr>
        @if ($payment->withholding_amount > 0)
            <tr><td>{{ __('billing.receipt_withholding') }}</td><td class="right">{{ $fmt($payment->withholding_amount) }}</td></tr>
        @endif
        <tr class="grand"><td>{{ __('billing.receipt_settled') }}</td><td class="right">{{ $fmt($payment->settledAmount()) }}</td></tr>
        <tr><td class="muted">{{ __('billing.receipt_balance') }}</td><td class="right muted">{{ $fmt($invoice->balance()) }}</td></tr>
    </table>

    <div class="sign">
        <p>{{ $date($payment->verified_at ?? $payment->paid_at) }}</p>
        <p>{{ __('billing.regards') }}</p>
        <div class="sign-space"></div>
        <p class="bold">{{ $company['signer_name'] ?: $company['name'] }}</p>
        @if ($company['signer_name'])<p class="small muted">{{ $company['signer_title'] }} · {{ $company['name'] }}</p>@endif
    </div>
@endsection
