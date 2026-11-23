@php
    $fmt = fn ($amount) => \App\Support\Money::format($amount, $locale);
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->locale($locale)->translatedFormat('j F Y') : '—';
    $doc = $quote;
    $stamp = in_array($quote->status->value, ['draft', 'accepted', 'declined', 'expired'], true) ? $quote->status->value : null;
@endphp
@extends('pdf.layout')

@section('title', __('billing.quote').' '.$quote->displayNumber())
@section('doc-title', __('billing.quote'))
@section('doc-number', $quote->displayNumber())

@section('content')
    @if ($stamp)
        <div class="stamp stamp-{{ $stamp }}">{{ __('billing.stamp.'.$stamp) }}</div>
    @endif

    <table>
        <tr>
            <td class="party">
                <p class="party-label">{{ __('billing.quote_to') }}</p>
                <p class="bold">{{ $quote->recipient_company ?: $quote->recipient_name }}</p>
                @if ($quote->recipient_company)<p>{{ $quote->recipient_name }}</p>@endif
                <p class="muted">{{ $quote->recipient_email }}</p>
            </td>
            <td>
                <table class="meta">
                    <tr><td class="label">{{ __('billing.number') }}</td><td class="bold">{{ $quote->displayNumber() }}</td></tr>
                    <tr><td class="label">{{ __('billing.issue_date') }}</td><td>{{ $date($quote->issue_date) }}</td></tr>
                    @if ($quote->valid_until)
                        <tr><td class="label">{{ __('billing.valid_until') }}</td><td class="bold">{{ $date($quote->valid_until) }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <p class="bold" style="margin-top: 16px; font-size: 11pt">{{ $quote->title }}</p>

    @include('pdf.partials.items')

    @if ($quote->notes)
        <div class="box"><p class="box-title">{{ __('billing.notes') }}</p><p class="pre">{{ $quote->notes }}</p></div>
    @endif

    @if ($quote->terms)
        <p class="small muted pre" style="margin-top: 14px"><span class="bold">{{ __('billing.terms') }}:</span> {{ $quote->terms }}</p>
    @endif

    @if ($quote->status->value === 'accepted' && $quote->accepted_by_name)
        <p class="small" style="margin-top: 14px">✓ {{ __('billing.accepted_by', ['name' => $quote->accepted_by_name, 'date' => $date($quote->responded_at)]) }}</p>
    @endif

    @if ($company['signer_name'])
        <div class="sign">
            <p>{{ __('billing.regards') }}</p>
            <div class="sign-space"></div>
            <p class="bold">{{ $company['signer_name'] }}</p>
            <p class="small muted">{{ $company['signer_title'] }} · {{ $company['name'] }}</p>
        </div>
    @endif
@endsection
