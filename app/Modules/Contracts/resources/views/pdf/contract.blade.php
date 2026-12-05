@php
    $s = \App\Modules\Sales\Services\DocumentPresenter::seller($c->store);
    $cu = $c->customer;
    $money = fn ($v) => number_format((float) $v, 2, ',', ' ').' €';
    $hours = fn ($m) => \App\Modules\Contracts\Services\ContractService::hours($m);
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Contrat {{ $c->number }}</title>
<style>
    @page { margin: 18mm 16mm 22mm 16mm; }
    * { font-family: 'DejaVu Sans', sans-serif; }
    body { font-size: 9pt; color: #1e293b; line-height: 1.45; }
    table { border-collapse: collapse; width: 100%; }
    .muted { color: #64748b; }
    .brand { font-size: 15pt; font-weight: bold; color: #0f172a; }
    .title { font-size: 17pt; font-weight: bold; color: #4338ca; text-align: right; }
    .box { border: 1px solid #cbd5e1; border-radius: 4px; padding: 8px 10px; }
    .label { font-size: 7pt; text-transform: uppercase; letter-spacing: .5px; color: #64748b; font-weight: bold; }
    .grid td { padding: 6px 8px; border-bottom: 1px solid #e2e8f0; }
    .grid td.k { width: 38%; color: #64748b; }
    .usage th { background: #eef2ff; color: #3730a3; font-size: 7.5pt; text-transform: uppercase; padding: 5px; text-align: left; }
    .usage td { padding: 5px; border-bottom: 1px solid #e2e8f0; }
    .footer { position: fixed; bottom: -14mm; left: 0; right: 0; font-size: 7pt; color: #64748b; text-align: center; border-top: 1px solid #e2e8f0; padding-top: 4px; }
    .sign td { height: 70px; vertical-align: top; border: 1px solid #cbd5e1; padding: 6px; width: 50%; }
</style>
</head>
<body>
<div class="footer">{{ $s['legal_name'] ?: $s['name'] }} · {{ $s['street'] }}, {{ $s['postal_code'] }} {{ $s['city'] }}@if($s['vat_number']) · TVA {{ $s['vat_number'] }}@endif</div>
<table>
    <tr>
        <td style="width: 55%; vertical-align: top;">
            <div class="brand">{{ $s['name'] }}</div>
            <div class="muted">{{ $s['street'] }}<br>{{ $s['postal_code'] }} {{ $s['city'] }}</div>
            <div class="muted">{{ collect([$s['phone'], $s['email']])->filter()->join(' · ') }}</div>
        </td>
        <td style="vertical-align: top;">
            <div class="title">Contrat de {{ mb_strtolower(\App\Modules\Contracts\Models\Contract::TYPES[$c->type] ?? 'service') }}</div>
            <div style="text-align: right; font-weight: bold; font-size: 11pt;">{{ $c->number }}</div>
            <div style="text-align: right;" class="muted">{{ \App\Modules\Contracts\Models\Contract::STATUSES[$c->status] }}</div>
        </td>
    </tr>
</table>

<table style="margin-top: 14px;">
    <tr>
        <td style="width: 50%; padding-right: 8px; vertical-align: top;">
            <div class="box"><div class="label">Client</div>
                <strong>{{ $cu->display_name }}</strong><br>
                @if($cu->street){{ $cu->street }}<br>{{ $cu->postal_code }} {{ $cu->city }}<br>@endif
                <span class="muted">{{ collect([$cu->email, $cu->phone ?: $cu->mobile])->filter()->join(' · ') }}</span>
                @if($cu->vat_number)<br>TVA : {{ $cu->vat_number }}@endif
            </div>
        </td>
        <td style="vertical-align: top;">
            <div class="box"><div class="label">Objet</div><strong>{{ $c->title }}</strong></div>
        </td>
    </tr>
</table>

<table class="grid" style="margin-top: 14px;">
    <tr><td class="k">Période</td><td>du {{ $c->starts_on->format('d/m/Y') }} au {{ $c->ends_on->format('d/m/Y') }} ({{ $c->duration_months }} mois)</td></tr>
    <tr><td class="k">Prix de la période</td><td>{{ (float) $c->price > 0 ? $money($c->price).' TVAC' : 'Inclus / gratuit' }}</td></tr>
    <tr><td class="k">Temps d'intervention inclus</td><td>{{ $hours($c->included_minutes) }}@if($c->included_minutes !== null) — utilisé : {{ $hours($c->used_minutes) }}, restant : {{ $hours($c->remainingMinutes()) }}@endif</td></tr>
    <tr><td class="k">Reconduction</td><td>{{ $c->auto_renew ? 'Tacite, pour une durée identique, sauf résiliation au moins '.$c->notice_days.' jours avant l\'échéance' : 'Non (renouvellement sur demande)' }}</td></tr>
</table>

@if($c->description)
    <div style="margin-top: 14px;"><div class="label">Conditions et prestations couvertes</div>{!! nl2br(e($c->description)) !!}</div>
@endif

@if($c->usages->isNotEmpty())
    <div class="label" style="margin-top: 16px;">Interventions imputées</div>
    <table class="usage">
        <tr><th>Date</th><th>Intervention</th><th style="text-align: right;">Durée</th></tr>
        @foreach($c->usages as $u)
            <tr><td>{{ $u->used_on->format('d/m/Y') }}</td><td>{{ $u->description }}</td><td style="text-align: right;">{{ $hours($u->minutes) }}</td></tr>
        @endforeach
    </table>
@endif

<table class="sign" style="margin-top: 24px;">
    <tr><td><div class="label">Pour {{ $s['name'] }}</div></td><td><div class="label">Pour le client (lu et approuvé)</div></td></tr>
</table>
<p class="muted" style="margin-top: 10px; font-size: 7.5pt;">Document généré le {{ now()->format('d/m/Y') }}. La facturation de chaque période fait l'objet d'une facture distincte.</p>
</body>
</html>
