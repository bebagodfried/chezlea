<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Commande #{{ $batch->order_id }} — Bon {{ $batch->numero }}</title>
    <style>
        * { box-sizing: border-box; } body { margin: 0; font: 13px monospace; color: #111; background: #f4f4f5; }
        main { max-width: 80mm; margin: 24px auto; } article { padding: 5mm; background: white; margin-bottom: 24px; }
        h1 { font-size: 18px; text-align: center; } h2 { font-size: 15px; text-align: center; } p { overflow-wrap: anywhere; } .muted { font-size: 11px; }
        .order-created-at { font-size: 14px; font-weight: bold; text-align: center; }
        .order-location { border-top: 1px dashed #888; border-bottom: 1px dashed #888; font-size: 21px; font-weight: bold; padding: 8px 0; text-align: center; }
        .line { font-size: 16px; border-top: 1px dashed #888; padding: 10px 0; } .total { border-top: 1px solid; padding-top: 12px; font-weight: bold; }
        .line, .total { break-inside: avoid; }
        .cut-mark { display: flex; align-items: center; justify-content: space-between; gap: 8px; border-top: 1px dashed #111; margin-top: 6mm; padding-top: 2mm; font-size: 10px; break-inside: avoid; break-before: avoid; }
        button { padding: 10px 18px; cursor: pointer; } nav { text-align: center; padding-top: 20px; }
        @page { size: 80mm auto; margin: 0; } @media print { body { background: white; } main { margin: 0; } nav { display: none; } article { margin: 0; break-after: page; } article:last-child { break-after: auto; } }
    </style>
</head>
<body data-print-transport="{{ $networkPrinting ? 'network' : 'browser' }}" data-print-document="{{ json_encode($networkDocument) }}">
<nav><button type="button" id="print-bons">Imprimer les deux bons</button><p id="print-error" role="alert" hidden></p></nav>
<main>
@foreach ($copies as $copy)
    <article data-ticket-type="{{ $copy->type }}">
        <h1>CHEZ LÉA</h1>
        <h2>{{ $copy->type === 'bon_cuisine' ? 'BON CUISINE' : 'TICKET DE CAISSE — À RÉGLER' }}</h2>

        @if ($copy->impression_origine_id)<p><strong>DUPLICATA</strong></p>@endif
        <p style="font-size: 19px; font-weight: bold; text-align: center;">Commande #{{ $batch->order_id }}</p>
        <p class="order-location">{{ $batch->order->type === 'a_emporter' ? 'À EMPORTER' : ($batch->order->table?->label ?? 'Sur place') }}</p>
        <p style="font-size: 21px; font-weight: bold; text-align: center;">BON N° {{ $batch->numero }}</p>
        <p style="text-align: center;">Serveur : {{ trim(($batch->order->server?->firstname ?? '') . ' ' . ($batch->order->server?->lastname ?? '')) ?: $batch->order->server?->username }}</p>
        <p class="order-created-at">Commande du {{ $batch->order->created_at->format('d/m/Y H:i') }}</p>

        @if ($batch->order->commentaire)<p><strong>Consigne :</strong> {{ $batch->order->commentaire }}</p>@endif
        @if ($batch->commentaire && $batch->commentaire !== $batch->order->commentaire)<p><strong>Complément :</strong> {{ $batch->commentaire }}</p>@endif

        @foreach ($batch->items as $item)
            @continue(in_array($item->status, ['cancelled', 'canceled'], true))
            @continue($copy->type === 'bon_cuisine' && $item->article?->hasStock())

            <div class="line">
                <strong style="font-size: 21px; ">{{ $item->quantity }} × {{ $item->designation ?? $item->article?->name }}</strong>
                @if ($item->commentaire)<p><strong>Consigne :</strong> {{ $item->commentaire }}</p>@endif
                @if ($copy->type === 'ticket_client')<p>{{ $item->price }} × {{ $item->quantity }} = {{ $item->price * $item->quantity }} XOF</p>@endif
            </div>
        @endforeach

        @if ($copy->type === 'ticket_client')
            <p class="total">Total de ce bon : {{ $batch->items->reject(fn ($item) => in_array($item->status, ['cancelled', 'canceled'], true))->sum(fn ($item) => $item->price * $item->quantity) }} XOF</p>
        @endif
        <footer class="cut-mark" data-cut-mark aria-label="Repère de découpe">
            <span aria-hidden="true">✂</span>
            <span>{{ $loop->iteration }} / {{ $loop->count }}</span>
        </footer>
    </article>
@endforeach
</main>
<script nonce="{{ $nonce }}" src="/network-printing.js"></script>
<script nonce="{{ $nonce }}">
    async function requestPrint() {
        const notice = document.getElementById('print-error');
        notice.hidden = true;

        if (document.body?.dataset?.printTransport === 'network') {
            if (!window.ChezLeaNetworkPrinting?.request) {
                notice.textContent = 'Service d’impression indisponible. Rechargez le document ; aucun autre envoi n’a été lancé.';
                notice.hidden = false;
                return;
            }
            return window.ChezLeaNetworkPrinting.request(JSON.parse(document.body.dataset.printDocument));
        }
        if (!window.chezleaDesktop?.printTicket) {
            window.print();
            return;
        }
        try {
            const result = await window.chezleaDesktop.printTicket();
            if (!result.ok) {
                notice.textContent = result.message;
                notice.hidden = false;
            }
        } catch {
            notice.textContent = 'Impossible de confirmer l’impression. Vérifiez l’imprimante avant de réessayer.';
            notice.hidden = false;
        }
    }
    document.getElementById('print-bons').addEventListener('click', requestPrint);
    window.addEventListener('load', requestPrint, { once: true });
</script>
</body>
</html>
