{{-- Inline styles on purpose: Tailwind does not compile classes in these views. --}}
<div x-data="{ copied: false }" style="display:flex;flex-direction:column;gap:10px;font-size:14px;">
    <div style="color:#9ca3af;">Anybody with this link can fill in the payout form for this prize. Send it only to the winner, for example in a Discord DM.</div>
    <input type="text" readonly value="{{ $claim->url() }}"
        x-on:click="$el.select()"
        style="width:100%;padding:8px 10px;border-radius:6px;background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.15);font-family:monospace;font-size:13px;color:inherit;" />
    <button type="button"
        x-on:click="navigator.clipboard.writeText(@js($claim->url())); copied = true; setTimeout(() => copied = false, 1500)"
        x-text="copied ? 'Copied' : 'Copy link'"
        style="align-self:flex-start;padding:7px 14px;border-radius:6px;border:none;cursor:pointer;font-weight:600;font-size:13px;color:white;"
        :style="copied ? 'background:#16a34a' : 'background:#2563eb'"></button>
</div>
