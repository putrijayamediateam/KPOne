@php
    // Renderer mc-a4-v3 (owner decision 2026-11-30): the clinic's current certificate template, English only.
    // Rendered once at issuance into the encrypted snapshot; every value is escaped. DRAFT banner only when the revision is not approved.
    $details = $snapshot['letterhead']['details'];
    $place = implode(', ', array_filter(array_intersect_key($details, array_flip(['postcode', 'city', 'state', 'country']))));
    // One phone style on every print (owner decision 2026-11-06): "Tel: 03-2123 4567", or "Tel: A / B" with a second phone.
    $tel = implode(' / ', array_filter([
        \App\Domain\Shared\PrintedPhone::format($details['phone'] ?? null),
        \App\Domain\Shared\PrintedPhone::format($details['phone_secondary'] ?? null),
    ]));
@endphp
<style>
.mc-sheet {color:#18181b;background:#fff;max-width:180mm;min-height:240mm;margin:auto;padding:12mm;font:11pt/1.6 Arial,sans-serif;overflow-wrap:break-word;box-sizing:border-box}
.mc-header {display:flex;gap:18px;align-items:center;border-bottom:1px solid #555;padding-bottom:14px;margin-bottom:18px}
.mc-logo {width:80px;height:80px;object-fit:cover;border-radius:50%;flex:none}
.mc-clinic {font-size:10pt;line-height:1.45}
.mc-clinic-name {display:block;font-size:13pt;font-weight:bold;text-transform:uppercase}
.mc-clinic-address {text-transform:uppercase}
.mc-draft {font-weight:bold;border:2px solid #555;padding:8px;text-align:center;margin-bottom:12px}
.mc-sheet h1 {font-size:20pt;font-weight:bold;text-align:center;margin:18px 0 14px;letter-spacing:.02em}
.mc-reference {text-align:right;font-size:10.5pt;line-height:1.6}
.mc-body {white-space:pre-wrap;line-height:2.1;margin:22px 0 10px}
.mc-u {text-decoration:underline}
.mc-reason {margin:6px 0}
.mc-closing {break-inside:avoid}
.mc-notice {text-align:center;font-size:9pt;letter-spacing:.06em;margin:34px 0 0;break-after:avoid}
.mc-signature {margin:25mm 0 0 auto;break-before:avoid;width:max-content;max-width:100%;text-align:center;break-inside:avoid}
.mc-signature-line {letter-spacing:.02em}
.mc-diagnosis {margin:6px 0}
.mc-evidence {font-size:9pt;margin-top:35px;border-top:1px solid #aaa;padding-top:8px}
@media(max-width:600px){.mc-sheet{padding:18px;min-height:0}.mc-header{flex-wrap:wrap}.mc-logo{width:60px;height:60px}.mc-signature-line{min-width:0}}
@page {size:A4 portrait;margin:15mm}
@media print {html,body{background:#fff!important;color:#18181b!important;margin:0}.mc-sheet{padding:0;max-width:none;min-height:0;color:#18181b!important;background:#fff!important;print-color-adjust:exact}.mc-draft{color:#18181b!important}.mc-header{break-inside:avoid}}
</style>
<article class="mc-sheet" lang="en">
    <header class="mc-header">
        @if($snapshot['letterhead']['logo'])
            <img class="mc-logo" src="{{ $snapshot['letterhead']['logo']['url'] }}" alt="Clinic logo">
        @endif
        <div class="mc-clinic">
            <strong class="mc-clinic-name">{{ $details['clinic_name'] }}</strong>
            <span class="mc-clinic-address">
                @foreach(['address_line_1', 'address_line_2'] as $key)
                    @if($details[$key]){{ $details[$key] }}<br>@endif
                @endforeach
                @if($place !== ''){{ $place }}<br>@endif
            </span>
            @if($details['email'])Email: {{ $details['email'] }}<br>@endif
            @if($tel !== '')Tel: {{ $tel }}@endif
        </div>
    </header>
    @unless($snapshot['productionApproved'] ?? false)
    <div class="mc-draft">DRAFT WORDING — awaiting doctor approval</div>
    @endunless
    <h1>{{ $snapshot['title'] }}</h1>
    <div class="mc-reference"><strong>MC No:</strong> {{ $snapshot['fields']['mc_number'] }}<br><strong>Date:</strong> {{ $snapshot['fields']['issue_date'] }}</div>
    {{-- Each piece is escaped with e(); only the fixed <strong> and class wrappers are markup. --}}
    <p class="mc-body">{!! collect($snapshot['wordingParts'])->map(fn (array $part): string => match ($part['style']) {
        'strong-u' => '<strong class="mc-u">'.e($part['text']).'</strong>',
        'strong' => '<strong>'.e($part['text']).'</strong>',
        default => e($part['text']),
    })->implode('') !!}</p>
    {{-- The diagnosis line prints only the text the patient consented to (the existing reason-consent rule); otherwise it stays blank. --}}
    <p class="mc-diagnosis"><strong>Diagnosis</strong>@if($snapshot['reason']) {{ $snapshot['reason'] }}@else ____________________________________________ @endif</p>
    <div class="mc-closing">
    <p class="mc-notice">(NOT VALID IN THE COURT OF LAW)</p>
    <div class="mc-signature"><div class="mc-signature-line">________________________</div><div>{{ $snapshot['fields']['doctor_name'] }} (MMC No: {{ \App\Domain\Shared\PrintedMmc::bare($snapshot['fields']['mmc_number']) }})</div></div>
    <p class="mc-evidence">Pre-signature content snapshot only. Not an archived signed original. Wet-sign the paper and retain a signed duplicate.<br>Issued at: {{ $snapshot['issuedAtLocal'] }} ({{ $snapshot['issuedAtZone'] }})&nbsp;· {{ strtoupper($snapshot['language']) }} revision {{ $snapshot['templateRevision'] }}&nbsp;· {{ $snapshot['rendererVersion'] }}</p>
    </div>
</article>
