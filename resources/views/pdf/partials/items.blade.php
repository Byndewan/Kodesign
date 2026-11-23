{{-- Tabel item + total. Variabel: $doc (Invoice|Quote), $fmt --}}
<table class="items">
    <thead>
        <tr>
            <th style="width: 50%">{{ __('billing.description') }}</th>
            <th class="num">{{ __('billing.qty') }}</th>
            <th class="num">{{ __('billing.price') }}</th>
            <th class="num">{{ __('billing.amount') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($doc->items as $item)
            <tr>
                <td class="pre">{{ $item['description'] }}</td>
                <td class="num">{{ rtrim(rtrim(number_format((float) $item['qty'], 2, $locale === 'en' ? '.' : ',', ''), '0'), '.,') }}{{ ! empty($item['unit']) ? ' '.$item['unit'] : '' }}</td>
                <td class="num">{{ $fmt($item['price']) }}</td>
                <td class="num">{{ $fmt($item['amount']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="totals">
    <tr><td>{{ __('billing.subtotal') }}</td><td class="right">{{ $fmt($doc->subtotal) }}</td></tr>
    @if ($doc->discount > 0)
        <tr><td>{{ __('billing.discount') }}</td><td class="right">− {{ $fmt($doc->discount) }}</td></tr>
    @endif
    @if ($doc->ppn_rate > 0)
        @if ($doc->discount > 0)
            <tr><td>{{ __('billing.dpp') }}</td><td class="right">{{ $fmt($doc->dpp()) }}</td></tr>
        @endif
        <tr><td>{{ __('billing.ppn', ['rate' => rtrim(rtrim(number_format($doc->ppn_rate, 2, $locale === 'en' ? '.' : ',', ''), '0'), '.,')]) }}</td><td class="right">{{ $fmt($doc->ppn_amount) }}</td></tr>
    @endif
    <tr class="grand"><td>{{ __('billing.total') }}</td><td class="right">{{ $fmt($doc->total) }}</td></tr>
    @if (! empty($showBalance) && $doc->amount_paid > 0)
        <tr><td>{{ __('billing.paid') }}</td><td class="right">− {{ $fmt($doc->amount_paid) }}</td></tr>
        <tr class="due"><td>{{ __('billing.balance') }}</td><td class="right">{{ $fmt($doc->balance()) }}</td></tr>
    @endif
</table>
