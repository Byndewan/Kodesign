@php
    $fmt = fn ($amount) => \App\Support\Money::format($amount, $locale);
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->locale($locale)->translatedFormat('j F Y') : '—';
    $doc = $invoice;
    $stamp = match ($invoice->status->value) {
        'draft' => 'draft',
        'paid' => 'paid',
        'void' => 'void',
        default => null,
    };
@endphp
@extends('pdf.layout')

@section('title', __('billing.invoice').' '.$invoice->displayNumber())
@section('doc-title', __('billing.invoice'))
@section('doc-number', $invoice->displayNumber())

@section('content')
    @if ($stamp)
        <div class="stamp stamp-{{ $stamp }}">{{ __('billing.stamp.'.$stamp) }}</div>
    @endif

    <table>
        <tr>
            <td class="party">
                <p class="party-label">{{ __('billing.bill_to') }}</p>
                <p class="bold">{{ $invoice->client->company ?: $invoice->client->name }}</p>
                @if ($invoice->client->company)<p>{{ $invoice->client->name }}</p>@endif
                <p class="muted">{{ $invoice->client->email }}</p>
                @if ($invoice->client->address)<p class="muted pre">{{ $invoice->client->address }}</p>@endif
            </td>
            <td>
                <table class="meta">
                    <tr><td class="label">{{ __('billing.number') }}</td><td class="bold">{{ $invoice->displayNumber() }}</td></tr>
                    <tr><td class="label">{{ __('billing.issue_date') }}</td><td>{{ $date($invoice->issue_date) }}</td></tr>
                    <tr><td class="label">{{ __('billing.due_date') }}</td><td class="bold">{{ $date($invoice->due_date) }}</td></tr>
                    @if ($invoice->project)
                        <tr><td class="label">{{ __('billing.project') }}</td><td>{{ $invoice->project->code }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <p class="bold" style="margin-top: 16px; font-size: 11pt">{{ $invoice->title }}</p>

    @include('pdf.partials.items', ['showBalance' => true])

    @if ($accounts->isNotEmpty() && $invoice->balance() > 0)
        <div class="box">
            <p class="box-title">{{ __('billing.payment_info') }}</p>
            <p class="small muted" style="margin-bottom: 6px">{{ __('billing.payment_info_text') }}</p>
            <table class="accounts">
                <tr>
                    <td>
                        <table>
                            @foreach ($accounts->where('type.value', '!=', 'qris') as $account)
                                <tr>
                                    <td style="width: 34%" class="muted">{{ __('billing.method.'.$account->type->value) }}</td>
                                    <td><span class="bold">{{ $account->provider }}</span> {{ $account->account_number }}
                                        @if ($account->account_name)<span class="muted">· {{ __('billing.account_name') }} {{ $account->account_name }}</span>@endif
                                    </td>
                                </tr>
                            @endforeach
                        </table>
                    </td>
                    @php($qris = $accounts->first(fn ($a) => $a->type->value === 'qris' && $a->qrisFile()))
                    @if ($qris)
                        <td style="width: 120px" class="right">
                            <img src="{{ \App\Services\Billing\PdfRenderer::imageDataUri($qris->qrisFile()) }}" class="qris" alt="QRIS">
                            <p class="small muted" style="text-align: center">{{ __('billing.scan_qris') }}</p>
                        </td>
                    @endif
                </tr>
            </table>
        </div>
    @endif

    @if ($invoice->notes)
        <div class="box"><p class="box-title">{{ __('billing.notes') }}</p><p class="pre">{{ $invoice->notes }}</p></div>
    @endif

    @if ($invoice->terms)
        <p class="small muted pre" style="margin-top: 14px"><span class="bold">{{ __('billing.terms') }}:</span> {{ $invoice->terms }}</p>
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
