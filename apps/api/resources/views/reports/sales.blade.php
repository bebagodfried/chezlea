<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Rapport des ventes - Chez Léa</title>
<style>
@page { margin: 40px 34px 44px; }
body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #263342; line-height: 1.45; }
h1 { font-size: 24px; color: #132b3c; margin: 0 0 8px; }
h2 { page-break-after: avoid; font-size: 15px; color: #075985; margin: 0 0 6px; }
p { margin: 4px 0; }
.brand { color: #0284c7; font-size: 10px; font-weight: bold; letter-spacing: 2px; margin-bottom: 12px; }
.muted { color: #5a6878; }
.meta { background: #f1f5f9; padding: 12px; margin: 14px 0; }
.summary { width: 100%; border-collapse: collapse; margin: 12px 0; }
.summary td { border: 1px solid #e2e8f0; width: 33%; padding: 10px; vertical-align: top; }
.value { font-size: 16px; font-weight: bold; color: #132b3c; display: block; margin-top: 3px; }
.section { margin-top: 22px; }
.section-meta { page-break-after: avoid; }
.report { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 12px; }
.report thead { display: table-header-group; }
.report th { background: #e0f2fe; color: #075985; text-align: left; padding: 7px 6px; border-bottom: 1px solid #7dd3fc; }
.report td { padding: 7px 6px; border-bottom: 1px solid #e2e8f0; vertical-align: top; overflow-wrap: break-word; word-wrap: break-word; }
.report tr { page-break-inside: avoid; }
.report tbody tr:nth-child(even) { background: #f8fafc; }
.number { text-align: right; white-space: nowrap; }
.footer { position: fixed; bottom: -26px; left: 0; right: 100px; font-size: 8px; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 5px; }
</style>
</head>
<body>
@php
    $money = static fn ($value): string => number_format((float) $value, 2, ',', ' ') . ' FCFA';
    $cancelWidths = ['updated_at' => 12, 'order_id' => 6, 'server_name' => 12, 'article_name' => 20, 'scope_label' => 9, 'quantity' => 5, 'amount' => 12, 'comment' => 24];
    $moneyKeys = ['gross_revenue', 'discounts', 'net_revenue', 'average_ticket', 'collected', 'refunded', 'net_collected', 'amount'];
@endphp
<div class="footer">Chez Léa - Rapport généré le {{ $generated }} ({{ $report['timezone'] }})</div>
<div class="brand">CHEZ LÉA / GESTION DU RESTAURANT</div>
<h1>Rapport complet des ventes</h1>
<p class="muted">Période du {{ $report['filters']['start_date'] }} au {{ $report['filters']['end_date'] }} inclus</p>
<div class="meta">
    <p><strong>Généré le :</strong> {{ $generated }} - Fuseau {{ $report['timezone'] }}</p>
    <p><strong>Serveur :</strong> {{ $serverLabel }} &nbsp; | &nbsp; <strong>Type :</strong> {{ $typeLabel }}</p>
    <p>Document consolidé : articles, familles, serveurs, types de commande, règlements et toutes les annulations de la période.</p>
</div>
<table class="summary">
<tr>
<td>Chiffre d’affaires net<span class="value">{{ $money($report['summary']['net_revenue']) }}</span><span class="muted">Brut : {{ $money($report['summary']['gross_revenue']) }}<br>Remises : {{ $money($report['summary']['discounts']) }}</span></td>
<td>Encaissements nets<span class="value">{{ $money($report['summary']['net_collected']) }}</span><span class="muted">Encaissé : {{ $money($report['summary']['collected']) }}<br>Remboursé : {{ $money($report['summary']['refunded']) }}</span></td>
<td>Commandes payées<span class="value">{{ $report['summary']['orders_count'] }}</span><span class="muted">{{ $report['summary']['quantity'] }} article(s) vendu(s)</span></td>
</tr>
<tr>
<td>Panier moyen net<span class="value">{{ $money($report['summary']['average_ticket']) }}</span><span class="muted">CA net / commandes payées</span></td>
<td>Brut annulé<span class="value">{{ $money($report['summary']['cancelled_amount']) }}</span><span class="muted">{{ $report['summary']['cancelled_orders'] }} commande(s) concernée(s), {{ $report['summary']['cancelled_quantity'] }} article(s)</span></td>
<td>Reste à payer actuel<span class="value">{{ $money($report['outstanding']['amount']) }}</span><span class="muted">{{ $report['outstanding']['orders_count'] }} commande(s) ouverte(s), toutes dates</span></td>
</tr>
</table>
<h2>Lecture du rapport</h2>
<p>Ventes : commandes payées, selon leur date de création. Lignes annulées exclues. Les montants par article et famille sont avant remises.</p>
<p>Règlements : opérations selon leur date d’encaissement, y compris paiements partiels et remboursements. Le filtre serveur désigne le serveur de la commande.</p>
<p>Annulations : date et motif tracés ; pour les anciennes opérations, date de mise à jour et commentaire disponibles. Les montants annulés sont bruts.</p>
<p>Stocks et restes à payer : situation actuelle à la génération, et non solde historique de fin de période. Les filtres serveur et type s’appliquent aux restes à payer.</p>
<p class="muted">Ce document présente les données enregistrées au moment de sa génération. Il ne constitue pas un reçu d’encaissement.</p>
@foreach ($sections as $section)
<div class="section" @if($loop->first) style="page-break-before: always;" @endif>
    <h2>{{ $section['title'] }}</h2>
    <p class="muted section-meta">{{ $report['filters']['start_date'] }} au {{ $report['filters']['end_date'] }} - {{ $serverLabel }} - {{ $typeLabel }} - {{ count($section['rows']) }} ligne(s)</p>
    <table class="report">
    <thead><tr>@foreach ($section['columns'] as $key => $column)<th @if($section['key'] === 'cancellations') style="width: {{ $cancelWidths[$key] }}%" @endif>{{ $column }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse ($section['rows'] as $row)
        <tr>@foreach ($section['columns'] as $key => $column)
        <td @class(['number' => in_array($key, $moneyKeys, true) || in_array($key, ['orders_count', 'quantity', 'stock', 'count'], true)])>{{ ($row[$key] ?? null) === null ? '—' : (in_array($key, $moneyKeys, true) ? $money($row[$key]) : $row[$key]) }}</td>
        @endforeach</tr>
    @empty
        <tr><td colspan="{{ count($section['columns']) }}">Aucune opération pour cette période et ces filtres.</td></tr>
    @endforelse
    </tbody>
    </table>
</div>
@endforeach
</body>
</html>
