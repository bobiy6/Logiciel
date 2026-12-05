@php
    $money = fn ($v) => number_format((float) $v, 2, ',', ' ').' €';
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', ' '), '0'), ',');
    $date = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d/m/Y') : '—';
    $s = $doc['seller']; $b = $doc['buyer'];
    $gross = $doc['price_mode'] === 'gross';
    $hasDiscount = collect($doc['lines'])->contains(fn ($l) => (float) $l['discount_percent'] > 0);
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>{{ $doc['kind_label'] }} {{ $doc['number'] }}</title>
<style>
    @page { margin: 18mm 16mm 22mm 16mm; }
    * { font-family: 'DejaVu Sans', sans-serif; }
    body { font-size: 9pt; color: #1e293b; line-height: 1.4; }
    table { border-collapse: collapse; width: 100%; }
    .muted { color: #64748b; }
    .small { font-size: 7.5pt; }
    .right { text-align: right; }
    .brand { font-size: 15pt; font-weight: bold; color: #0f172a; }
    .doc-title { font-size: 17pt; font-weight: bold; color: #4338ca; text-align: right; }
    .doc-number { font-size: 11pt; font-weight: bold; text-align: right; }
    .box { border: 1px solid #cbd5e1; border-radius: 4px; padding: 8px 10px; }
    .label { font-size: 7pt; text-transform: uppercase; letter-spacing: .5px; color: #64748b; font-weight: bold; }
    .lines th { background: #eef2ff; color: #3730a3; font-size: 7.5pt; text-transform: uppercase; padding: 6px 5px; text-align: left; }
    .lines td { padding: 6px 5px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
    .totals td { padding: 3px 5px; }
    .totals .grand td { font-size: 11pt; font-weight: bold; border-top: 2px solid #1e293b; padding-top: 6px; }
    .draft { position: fixed; top: 38%; left: 8%; font-size: 70pt; color: #e2e8f0; transform: rotate(-30deg); font-weight: bold; z-index: -1; }
    .footer { position: fixed; bottom: -14mm; left: 0; right: 0; font-size: 7pt; color: #64748b; text-align: center; border-top: 1px solid #e2e8f0; padding-top: 4px; }
    .mentions p { margin: 2px 0; }
</style>
</head>
<body>
@if ($doc['is_draft'])
    <div class="draft">BROUILLON</div>
@endif

<div class="footer">
    {{ $s['legal_name'] }}@if($s['legal_form']) {{ $s['legal_form'] }}@endif
    · {{ $s['street'] }}, {{ $s['postal_code'] }} {{ $s['city'] }}
    @if($s['company_number']) · {{ $s['company_number_label'] }} {{ $s['company_number'] }}@endif
    @if($s['vat_number']) · TVA {{ $s['vat_number'] }}@endif
    @foreach ($s['legal'] ?? [] as $key => $field)
        @if (! in_array($key, ['iban', 'bic'])) · {{ $field['label'] }} : {{ $field['value'] }}@endif
    @endforeach
    @if(! empty($s['legal']['iban'])) · IBAN {{ $s['legal']['iban']['value'] }}@endif
    @if(! empty($s['legal']['bic'])) · BIC {{ $s['legal']['bic']['value'] }}@endif
</div>

<table>
    <tr>
        <td style="width: 55%; vertical-align: top;">
            <div class="brand">{{ $s['name'] }}</div>
            <div>{{ $s['legal_name'] }}@if($s['legal_form']) {{ $s['legal_form'] }}@endif</div>
            <div class="muted">{{ $s['street'] }}<br>{{ $s['postal_code'] }} {{ $s['city'] }} ({{ $s['country_name'] }})</div>
            <div class="muted">{{ collect([$s['phone'], $s['email'], $s['website']])->filter()->join(' · ') }}</div>
            @if($s['vat_number'])<div class="muted">TVA : {{ $s['vat_number'] }}</div>@endif
            @if($s['company_number'])<div class="muted">{{ $s['company_number_label'] }} : {{ $s['company_number'] }}</div>@endif
        </td>
        <td style="width: 45%; vertical-align: top;">
            <div class="doc-title">{{ $doc['kind_label'] }}</div>
            <div class="doc-number">{{ $doc['number'] ?: 'Brouillon — sans numéro' }}</div>
            <table style="margin-top: 6px;">
                <tr><td class="muted right">Date</td><td class="right" style="width: 40%;">{{ $date($doc['issue_date']) }}</td></tr>
                @if ($doc['kind'] === 'quote')
                    <tr><td class="muted right">Valable jusqu'au</td><td class="right">{{ $date($doc['valid_until']) }}</td></tr>
                @else
                    @if ($doc['supply_date'])<tr><td class="muted right">Date de prestation</td><td class="right">{{ $date($doc['supply_date']) }}</td></tr>@endif
                    @if ($doc['due_date'])<tr><td class="muted right">Échéance</td><td class="right">{{ $date($doc['due_date']) }}</td></tr>@endif
                @endif
                @if ($doc['ticket_number'])<tr><td class="muted right">Réparation</td><td class="right">{{ $doc['ticket_number'] }}</td></tr>@endif
                @if (! empty($doc['quote_number']))<tr><td class="muted right">Devis</td><td class="right">{{ $doc['quote_number'] }}</td></tr>@endif
            </table>
        </td>
    </tr>
</table>

<table style="margin-top: 14px;">
    <tr>
        <td style="width: 50%;"></td>
        <td style="width: 50%;">
            <div class="box">
                <div class="label">{{ $doc['kind'] === 'quote' ? 'Devis pour' : 'Facturé à' }}</div>
                <div style="font-weight: bold; font-size: 10pt;">{{ $b['name'] }}@if($b['legal_form']) {{ $b['legal_form'] }}@endif</div>
                @if ($b['contact'])<div>À l'attention de {{ $b['contact'] }}</div>@endif
                @if ($b['street'])<div>{{ $b['street'] }}</div>@endif
                @if ($b['postal_code'] || $b['city'])<div>{{ $b['postal_code'] }} {{ $b['city'] }}@if($b['country_code'] && $b['country_code'] !== $s['country_code']) ({{ $b['country_code'] }})@endif</div>@endif
                @if ($b['vat_number'])<div>TVA : {{ $b['vat_number'] }}</div>@endif
                @if ($b['company_number'] && ! $b['vat_number'])<div>N° d'entreprise : {{ $b['company_number'] }}</div>@endif
            </div>
        </td>
    </tr>
</table>

@if ($doc['kind'] === 'credit_note' && ! empty($doc['credited_number']))
    <p style="margin-top: 12px;"><strong>Note de crédit relative à la facture {{ $doc['credited_number'] }}</strong>@if($doc['credited_date']) du {{ $date($doc['credited_date']) }}@endif.</p>
@endif
@if ($doc['title'])
    <p style="margin-top: 12px; font-weight: bold; font-size: 10pt;">{{ $doc['title'] }}</p>
@endif
@if ($doc['device'])
    <p class="muted" style="margin: 2px 0 0;">Appareil : {{ $doc['device'] }}</p>
@endif

<table class="lines" style="margin-top: 10px;">
    <thead>
        <tr>
            <th>Description</th>
            <th class="right" style="width: 9%;">Qté</th>
            <th class="right" style="width: 14%;">Prix unit. {{ $gross ? 'TVAC' : 'HTVA' }}</th>
            @if ($hasDiscount)<th class="right" style="width: 8%;">Remise</th>@endif
            <th class="right" style="width: 8%;">TVA</th>
            <th class="right" style="width: 14%;">Total {{ $gross ? 'TVAC' : 'HTVA' }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($doc['lines'] as $line)
            <tr>
                <td>{!! nl2br(e($line['description'])) !!}</td>
                <td class="right">{{ $qty($line['quantity']) }}</td>
                <td class="right">{{ $money($line['unit_price']) }}</td>
                @if ($hasDiscount)<td class="right">{{ (float) $line['discount_percent'] > 0 ? rtrim(rtrim(number_format((float) $line['discount_percent'], 2, ',', ''), '0'), ',').' %' : '' }}</td>@endif
                <td class="right">{{ ! empty($line['margin']) ? 'Marge' : rtrim(rtrim(number_format((float) $line['vat_rate'], 2, ',', ''), '0'), ',').' %' }}</td>
                <td class="right">{{ $money($line['total']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table style="margin-top: 10px;">
    <tr>
        <td style="width: 52%; vertical-align: top;">
            @if (count($doc['vat_breakdown']))
            <table class="small" style="width: 95%;">
                <tr class="muted"><td><strong>Taux TVA</strong></td><td class="right"><strong>Base HTVA</strong></td><td class="right"><strong>TVA</strong></td></tr>
                @foreach ($doc['vat_breakdown'] as $row)
                    <tr><td>{{ rtrim(rtrim(number_format((float) $row['rate'], 2, ',', ''), '0'), ',') }} %</td><td class="right">{{ $money($row['base']) }}</td><td class="right">{{ $money($row['vat']) }}</td></tr>
                @endforeach
            </table>
            @endif
            @if (! empty($doc['has_margin']))
                <p class="small muted">Biens d'occasion : prix toutes taxes comprises, TVA non mentionnée (régime de la marge).</p>
            @endif
            @if (! empty($doc['qr']))
                <table style="margin-top: 10px;"><tr>
                    <td style="width: 90px;"><img src="{{ $doc['qr'] }}" style="width: 85px; height: 85px;"></td>
                    <td class="small muted" style="vertical-align: middle;">Scannez ce code avec votre application bancaire pour payer {{ $money($doc['balance']) }} par virement.</td>
                </tr></table>
            @endif
        </td>
        <td style="width: 48%; vertical-align: top;">
            <table class="totals">
                @if (empty($doc['has_margin']))
                    <tr><td class="muted">Total HTVA</td><td class="right">{{ $money($doc['total_net']) }}</td></tr>
                    <tr><td class="muted">TVA</td><td class="right">{{ $money($doc['total_vat']) }}</td></tr>
                @elseif ((float) $doc['total_vat'] > 0)
                    <tr><td class="muted">Dont TVA (hors biens d'occasion)</td><td class="right">{{ $money($doc['total_vat']) }}</td></tr>
                @endif
                <tr class="grand"><td>Total TVAC</td><td class="right">{{ $money($doc['total_gross']) }}</td></tr>
                @if ($doc['kind'] === 'invoice' && ! $doc['is_draft'] && ((float) $doc['amount_paid'] > 0 || (float) $doc['amount_credited'] > 0))
                    @if ((float) $doc['amount_paid'] > 0)<tr><td class="muted">Déjà payé</td><td class="right">− {{ $money($doc['amount_paid']) }}</td></tr>@endif
                    @if ((float) $doc['amount_credited'] > 0)<tr><td class="muted">Crédité</td><td class="right">− {{ $money($doc['amount_credited']) }}</td></tr>@endif
                    <tr><td><strong>Reste à payer</strong></td><td class="right"><strong>{{ $money($doc['balance']) }}</strong></td></tr>
                @endif
            </table>
        </td>
    </tr>
</table>

@if ($doc['kind'] === 'invoice' && ! $doc['is_draft'] && (float) $doc['balance'] > 0)
    <div class="box" style="margin-top: 12px;">
        <strong>Paiement</strong> — à régler @if($doc['due_date'])pour le {{ $date($doc['due_date']) }}@endif
        @if (! empty($s['legal']['iban'])) par virement sur le compte {{ $s['legal']['iban']['value'] }}@if(! empty($s['legal']['bic'])) (BIC {{ $s['legal']['bic']['value'] }})@endif @endif
        @if ($doc['payment_reference'])<br>Communication : <strong>{{ $doc['payment_reference'] }}</strong>@endif
    </div>
@endif

@if ($doc['notes'])
    <div style="margin-top: 12px;">{!! nl2br(e($doc['notes'])) !!}</div>
@endif

@if ($doc['kind'] === 'quote')
    <table style="margin-top: 18px;">
        <tr>
            <td style="width: 55%;" class="small muted">{{ $doc['footer'] }}</td>
            <td style="width: 45%;">
                <div class="box" style="height: 60px;">
                    <div class="label">Bon pour accord — date et signature</div>
                    @if (! empty($doc['accepted_at']))
                        <div style="margin-top: 6px;">Accepté le {{ \Illuminate\Support\Carbon::parse($doc['accepted_at'])->format('d/m/Y à H:i') }} par {{ $doc['accepted_by_name'] }}</div>
                    @endif
                </div>
            </td>
        </tr>
    </table>
@elseif ($doc['footer'])
    <p class="small muted" style="margin-top: 14px;">{{ $doc['footer'] }}</p>
@endif

@if (count($doc['mentions']))
    <div class="mentions small muted" style="margin-top: 10px;">
        @foreach ($doc['mentions'] as $mention)<p>{{ $mention }}</p>@endforeach
    </div>
@endif
</body>
</html>
