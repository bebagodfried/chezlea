<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bons de commande — {{ $batch->order->uuid }} / {{ $batch->numero }}</title>
    <style>
        * { box-sizing: border-box; } body { margin: 0; font: 13px monospace; color: #111; background: #f4f4f5; }
        main { max-width: 80mm; margin: 24px auto; } article { padding: 5mm; background: white; margin-bottom: 24px; }
        h1 { font-size: 18px; text-align: center; } h2 { font-size: 15px; } p { overflow-wrap: anywhere; } .muted { font-size: 11px; }
        .line { border-top: 1px dashed #888; padding: 10px 0; } .total { border-top: 1px solid; padding-top: 12px; font-weight: bold; }
        button { padding: 10px 18px; cursor: pointer; } nav { text-align: center; padding-top: 20px; }
        @page { size: 80mm auto; margin: 0; } @media print { body { background: white; } main { margin: 0; } nav { display: none; } article { margin: 0; break-after: page; } article:last-child { break-after: auto; } }
    </style>
</head>
<body>
<nav><button type="button" id="print-bons">Imprimer les deux bons</button></nav>
<main>
@foreach ($copies as $copy)
    <article data-ticket-type="{{ $copy->type }}">
        <h1>CHEZ LÉA</h1>
        <h2>{{ $copy->type === 'bon_cuisine' ? 'BON CUISINE' : 'TICKET DE CAISSE — À RÉGLER' }}</h2>
        <p>{{ $batch->numero > 1 ? 'COMPLÉMENT' : 'COMMANDE' }} · Bon n° {{ $batch->numero }}</p>
        @if ($copy->impression_origine_id)<p><strong>DUPLICATA</strong></p>@endif
        <p class="muted">Commande : {{ $batch->order->uuid }}<br>Bon : {{ $batch->uuid }}<br>Document : {{ $copy->uuid }}<br>{{ $copy->created_at->format('d/m/Y H:i:s') }}</p>
        <p>{{ $batch->order->type === 'a_emporter' ? 'À EMPORTER' : ($batch->order->table?->label ?? 'Sur place') }}<br>Serveur : {{ trim(($batch->order->server?->firstname ?? '') . ' ' . ($batch->order->server?->lastname ?? '')) ?: $batch->order->server?->username }} · #{{ $batch->order->server_id }}</p>
        @if ($batch->order->commentaire)<p><strong>Commande :</strong> {{ $batch->order->commentaire }}</p>@endif
        @if ($batch->commentaire && $batch->commentaire !== $batch->order->commentaire)<p><strong>Complément :</strong> {{ $batch->commentaire }}</p>@endif
        @foreach ($batch->items as $item)
            @continue(in_array($item->status, ['cancelled', 'canceled'], true))
            @continue($copy->type === 'bon_cuisine' && $item->article?->hasStock())
            <div class="line">
                <strong>{{ $item->quantity }} × {{ $item->designation ?? $item->article?->name }}</strong>
                @if ($item->article?->description)<p>{{ $item->article->description }}</p>@endif
                @if ($item->commentaire)<p>{{ $item->commentaire }}</p>@endif
                @if ($copy->type === 'ticket_client')<p>{{ $item->price }} × {{ $item->quantity }} = {{ $item->price * $item->quantity }} XOF</p>@endif
            </div>
        @endforeach
        @if ($copy->type === 'ticket_client')
            <p class="total">Total de ce bon : {{ $batch->items->reject(fn ($item) => in_array($item->status, ['cancelled', 'canceled'], true))->sum(fn ($item) => $item->price * $item->quantity) }} XOF</p>
            <p class="muted">Bon de commande uniquement. Ce document ne constitue pas un reçu de règlement. Les remises et paiements figurent sur le reçu de caisse.</p>
        @endif
    </article>
@endforeach
</main>
<script nonce="{{ $nonce }}">document.getElementById('print-bons').addEventListener('click', function () { window.print(); }); window.addEventListener('load', function () { window.print(); }, { once: true });</script>
</body>
</html>
