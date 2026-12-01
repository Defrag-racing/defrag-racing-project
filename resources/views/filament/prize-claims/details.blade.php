{{-- Inline styles on purpose: Tailwind does not compile classes in these views. --}}
@php
    $d = $claim->details ?? [];
    $rows = [];
    switch ($claim->method) {
        case 'iban':
            $rows = ['Account holder' => $d['holder'] ?? '', 'IBAN' => $d['iban'] ?? '', 'BIC / SWIFT' => $d['bic'] ?? ''];
            break;
        case 'revolut':
            $rows = ['Revolut' => $d['revolut'] ?? ''];
            break;
        case 'crypto':
            $rows = ['Coin' => $d['coin'] ?? '', 'Network' => $d['network'] ?? '', 'Address' => $d['address'] ?? ''];
            break;
        case 'steam':
            $rows = ['Steam login name' => $d['steam_login'] ?? ''];
            break;
        case 'donate':
            $rows = ['Give back to' => \App\Models\PrizeClaim::DONATE_TARGETS[$claim->claimable_type][$claim->donate_target] ?? $claim->donate_target];
            break;
    }
    $rows = array_filter($rows, fn ($v) => $v !== '' && $v !== null);
    $amount = $claim->amount();
    $isEur = $claim->currency() === 'EUR';
@endphp
<div style="display:flex;flex-direction:column;gap:10px;font-size:14px;">
    <div style="color:#9ca3af;">{{ $claim->sourceLabel() }} &middot; {{ \App\Models\PrizeClaim::METHODS[$claim->method] ?? $claim->method }}
        &middot; filled in {{ $claim->submitted_at?->format('Y-m-d H:i') }}</div>

    @foreach ($rows as $label => $value)
        <div x-data="{ copied: false }" style="display:flex;align-items:center;gap:8px;">
            <div style="width:130px;color:#9ca3af;flex-shrink:0;">{{ $label }}</div>
            <code style="flex:1;padding:6px 8px;background:rgba(255,255,255,0.06);border-radius:6px;word-break:break-all;">{{ $value }}</code>
            <button type="button"
                x-on:click="navigator.clipboard.writeText(@js($value)); copied = true; setTimeout(() => copied = false, 1500)"
                x-text="copied ? 'Copied' : 'Copy'"
                style="padding:5px 10px;border-radius:6px;border:none;cursor:pointer;font-weight:600;font-size:12px;color:white;"
                :style="copied ? 'background:#16a34a' : 'background:#2563eb'"></button>
        </div>
    @endforeach

    @if (! empty($d['note']))
        <div style="padding:8px 10px;background:rgba(255,255,255,0.04);border-left:3px solid #6b7280;border-radius:4px;">
            <div style="color:#9ca3af;font-size:12px;margin-bottom:2px;">Message from the winner</div>
            {{ $d['note'] }}
        </div>
    @endif

    @if ($claim->method === 'steam')
        <div style="padding:10px 12px;background:rgba(59,130,246,0.1);border:1px solid rgba(59,130,246,0.3);border-radius:8px;line-height:1.6;">
            <div style="font-weight:700;margin-bottom:4px;">Steam wallet through plati.market + Binance Pay</div>
            @if ($isEur)
                <div>"Buy for" must show: <b>{{ number_format($amount / \App\Models\PrizeClaim::STEAM_BINANCE_FEE, 2) }} EUR</b>
                    (prize {{ number_format($amount, 2) }} EUR / 1.064, Binance Pay adds 6.4 %).</div>
                <div>RUB to enter, first guess: <b>about {{ number_format($amount * \App\Models\PrizeClaim::STEAM_RUB_PER_EUR, 0, '.', ' ') }} RUB</b>
                    (x 86, the October 2026 rate). Rates move: check the USD amount on the payment.</div>
            @else
                <div>The prize is in {{ $claim->currency() }}. Convert it to EUR first, then divide by 1.064 for "Buy for".</div>
            @endif
            <div style="color:#9ca3af;">The winner loses about 10 % to the resale and the gateway; the form told them so.</div>
        </div>
    @endif
</div>
