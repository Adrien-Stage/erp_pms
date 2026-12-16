@php
    $t = $report['totals'];
    $cur = $report['currency'];
    $money = function ($c) {
        $cents = (int) ($c ?? 0);
        return number_format($cents / 100, ($cents % 100 !== 0) ? 2 : 0, ',', ' ');
    };
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <style>
        * { font-family: DejaVu Sans, sans-serif; }
        body { color: #1e293b; font-size: 11px; margin: 0; }
        h1 { font-size: 20px; margin: 0 0 2px; color: #7122FA; }
        .sub { color: #64748b; font-size: 10px; margin-bottom: 16px; }
        h2 { font-size: 13px; margin: 18px 0 6px; color: #121316; border-bottom: 2px solid #e2e8f0; padding-bottom: 3px; }
        table { width: 100%; border-collapse: collapse; margin-top: 4px; }
        th { background: #7122FA; color: #fff; text-align: left; padding: 5px 7px; font-size: 9px; text-transform: uppercase; }
        td { padding: 5px 7px; border-bottom: 1px solid #e2e8f0; font-size: 10px; }
        .num { text-align: right; }
        .kpi { width: 100%; margin-bottom: 6px; }
        .kpi td { border: none; padding: 6px 8px; }
        .kpi .box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; }
        .kpi .label { font-size: 9px; color: #64748b; text-transform: uppercase; }
        .kpi .value { font-size: 14px; font-weight: bold; color: #121316; }
        .bar-track { background: #f1f5f9; border-radius: 3px; height: 8px; width: 100%; }
        .bar { background: #7122FA; height: 8px; border-radius: 3px; }
        .neg { color: #dc2626; }
        .foot { margin-top: 24px; color: #94a3b8; font-size: 9px; text-align: center; }
    </style>
</head>
<body>
    <h1>Rapport financier consolidé</h1>
    <div class="sub">
        Propriétaire : {{ $ownerName }} · Période : {{ $report['range_label'] ?: $report['period'] }} · {{ $report['count'] }} établissement(s) · Généré le {{ $report['generated_at'] }}
    </div>

    <table class="kpi">
        <tr>
            <td class="box"><div class="label">Revenu total</div><div class="value">{{ $money($t['revenue']['total']) }} {{ $cur }}</div></td>
            <td class="box"><div class="label">Encaissé</div><div class="value">{{ $money($t['collected']) }} {{ $cur }}</div></td>
            <td class="box"><div class="label">Dépenses & achats</div><div class="value">{{ $money($t['expenses']) }} {{ $cur }}</div></td>
            <td class="box"><div class="label">Résultat net</div><div class="value">{{ $money($t['net']) }} {{ $cur }}</div></td>
            <td class="box"><div class="label">Trésorerie</div><div class="value">{{ $money($t['treasury_total'] ?? 0) }} {{ $cur }}</div></td>
        </tr>
    </table>

    <h2>Revenus par pôle</h2>
    @php
        $poles = [
            ['Hôtel', $t['revenue']['hotel']],
            ['Restaurant', $t['revenue']['restaurant']],
            ['Boutique', $t['revenue']['shop']],
            ['Banquets', $t['revenue']['banquet'] ?? 0],
        ];
        $maxPole = max(1, $t['revenue']['hotel'], $t['revenue']['restaurant'], $t['revenue']['shop'], $t['revenue']['banquet'] ?? 0);
    @endphp
    <table>
        @foreach($poles as $p)
            <tr>
                <td style="width:22%">{{ $p[0] }}</td>
                <td style="width:55%"><div class="bar-track"><div class="bar" style="width: {{ $maxPole > 0 ? round($p[1] / $maxPole * 100) : 0 }}%"></div></div></td>
                <td class="num" style="width:23%"><strong>{{ $money($p[1]) }}</strong> {{ $cur }}</td>
            </tr>
        @endforeach
    </table>

    <h2>Facturation, créances & dettes</h2>
    <table>
        <tr><th>Facturé</th><th>Créances clients</th><th>Dettes fournisseurs</th><th>Écart de caisse</th></tr>
        <tr>
            <td>{{ $money($t['invoiced']) }} {{ $cur }}</td>
            <td class="{{ ($t['receivables_due'] ?? $t['due']) > 0 ? 'neg' : '' }}">{{ $money($t['receivables_due'] ?? $t['due']) }} {{ $cur }}</td>
            <td class="{{ ($t['payables_due'] ?? 0) > 0 ? 'neg' : '' }}">{{ $money($t['payables_due'] ?? 0) }} {{ $cur }}</td>
            <td class="{{ $t['cash_discrepancy'] < 0 ? 'neg' : '' }}">{{ $money($t['cash_discrepancy']) }} {{ $cur }}</td>
        </tr>
    </table>

    <h2>Détail par établissement</h2>
    <table>
        <tr><th>Établissement</th><th class="num">Revenu</th><th class="num">Encaissé</th><th class="num">Créances</th><th class="num">Dettes fourn.</th><th class="num">Dépenses</th><th class="num">Net</th></tr>
        @foreach($report['establishments'] as $e)
            <tr>
                <td>{{ $e['name'] }}</td>
                <td class="num">{{ $money($e['revenue']) }}</td>
                <td class="num">{{ $money($e['collected']) }}</td>
                <td class="num {{ ($e['receivables_due'] ?? $e['due']) > 0 ? 'neg' : '' }}">{{ $money($e['receivables_due'] ?? $e['due']) }}</td>
                <td class="num">{{ $money($e['payables_due'] ?? 0) }}</td>
                <td class="num">{{ $money($e['expenses']) }}</td>
                <td class="num"><strong>{{ $money($e['net']) }}</strong></td>
            </tr>
        @endforeach
    </table>

    @if(count($report['expenses']) > 0)
        <h2>Dépenses & achats (top 30)</h2>
        <table>
            <tr><th>Établissement</th><th>Source</th><th class="num">Montant</th><th>Motif</th><th>Par</th><th>Date</th></tr>
            @foreach(array_slice($report['expenses'], 0, 30) as $e)
                <tr>
                    <td>{{ $e['establishment'] ?? '' }}</td>
                    <td>{{ $e['source'] ?? 'Caisse' }}</td>
                    <td class="num">{{ $money($e['amount'] ?? 0) }} {{ $cur }}</td>
                    <td>{{ $e['reason'] ?? '' }}</td>
                    <td>{{ $e['user'] ?? '' }}</td>
                    <td>{{ $e['at'] ?? '' }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <div class="foot">WeTchah ERP — Montants exacts en {{ $cur }}.</div>
</body>
</html>
