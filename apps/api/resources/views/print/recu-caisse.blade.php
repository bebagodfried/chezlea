<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reçu de règlement</title>
    <style>
        * { box-sizing: border-box; }
        body { font: 12px DejaVu Sans, Arial, sans-serif; color: #111; background: #f4f4f5; margin: 0; }
        main { max-width: 80mm; margin: 24px auto; }
        .copy { padding: 5mm; margin-bottom: 24px; background: white; overflow-wrap: anywhere; }
        h1, h2, p { margin: 0 0 7px; } h1 { font-size: 18px; } h2 { font-size: 15px; }
        header { text-align: center; margin-bottom: 12px; }
        .brand-header { display: flex; align-items: center; gap: 3mm; margin-bottom: 3mm; }
        .brand-header img { width: 20mm; height: 20mm; object-fit: contain; flex-shrink: 0; }
        .fiscal { flex: 1; text-align: right; font-size: 9px; line-height: 1.45; }
        .order { border-top: 1px dashed #888; padding: 10px 0; }
        table { width: 100%; border-collapse: collapse; margin: 8px 0; table-layout: fixed; }
        th, td { text-align: right; vertical-align: top; padding: 3px 2px; font-size: 11px; }
        th, td { border: 1px solid #aaa; }
        .reference { width: 12%; text-align: left; }
        .designation { width: 42%; text-align: left; }
        .price { width: 23%; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; }
        .muted { font-size: 10px; } .item { border-top: 1px dotted #aaa; padding: 8px 0; }
        .total { border-top: 1px solid; padding-top: 10px; font-weight: bold; }
        .no-print { padding: 16px; text-align: center; }
        @page { size: 80mm auto; margin: 0; }
        @media print { .no-print { display: none; } body { background: white; } main { margin: 0; } .copy { margin: 0; break-after: page; } .copy:last-child { break-after: auto; } }
    </style>
</head>
<body data-print-transport="{{ $networkPrinting ? 'network' : 'browser' }}" data-print-document="{{ json_encode($networkDocument) }}">
    <div class="no-print">
        <button type="button" id="print-receipt">Imprimer / Enregistrer en PDF</button>
        <p class="muted">Ticket client. Vérifiez l’imprimante sélectionnée.</p>
        <p id="print-error" role="alert" hidden></p>
    </div>
    <main>
    @foreach ($copies as $copy)
        <article class="copy" data-ticket-type="{{ $copy['type'] }}">
            <header>
                @php($branding = \App\Support\ReceiptBranding::details())
                <div class="brand-header">
                    <img src="{{ $branding['logo'] }}" alt="Chez Léa">
                    <div class="fiscal">@foreach($branding['lines'] as $info)<div>{{ $info }}</div>@endforeach</div>
                </div>
                <h2>TICKET CLIENT</h2>
            </header>
            
            <p class="muted">N° {{ $encaissement->uuid }}<br>Date : {{ $encaissement->encaisse_le?->format('d/m/Y H:i') ?? $date }}</p>
            <p>Caissier : {{ $cashier?->username ?? '-' }}</p>
            
            @foreach ($details as $line)
                @php($items = collect($line['items'] ?? []))
                
                <section class="order">
                    <p><strong>Commande #{{ $line['order_id'] ?? '-' }}</strong></p>
                    <p class="muted">Commande du {{ $line['created_at'] ?? '-' }}</p>
                    <p>{{ ($line['type'] ?? '') === 'a_emporter' ? 'À EMPORTER' : ($line['table'] ?? 'Sur place') }}<br>Serveur : {{ $line['server_name'] ?? '-' }} @if(isset($line['server_id'])) · #{{ $line['server_id'] }} @endif</p>
                    
                    @if (!empty($line['commentaire']))<p>Consigne : {{ $line['commentaire'] }}</p>@endif
                    <table>
                        <colgroup><col class="reference"><col class="designation"><col class="price"><col class="price"></colgroup>
                        <thead><tr><th class="reference">Réf.</th><th class="designation">Désignation</th><th>P.U.</th><th>P.T.</th></tr></thead>
                        
                        <tbody>
                        @foreach ($items as $item)
                            <tr>
                                <td class="reference">{{ $item['article_id'] ?? (isset($item['order_item_id']) ? 'L'.$item['order_item_id'] : '—') }}</td>
                                <td class="designation"><strong>{{ $item['quantity'] }} × {{ $item['designation'] }}</strong>
                                    @if(!empty($item['commentaire']))<br><strong>Consigne :</strong> {{ $item['commentaire'] }}@endif
                                </td>
                                <td>{{ $item['price'] }}</td><td>{{ $item['total'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    
                    @if ($items->isEmpty())<p>Détails des articles indisponibles.</p>@endif
                    <p class="muted">Total initial : {{ $line['total'] ?? '0.00' }} FCFA<br>Annulé : {{ $line['annule'] ?? '0.00' }} FCFA<br>Remise de ce règlement : {{ $line['remise'] ?? '0.00' }} FCFA<br>Encaissé : {{ $line['montant'] ?? '0.00' }} FCFA<br>Solde restant : {{ $line['solde'] ?? '0.00' }} FCFA</p>
                </section>
            @endforeach
            <p>Mode : {{ \App\Support\PaymentMode::label($encaissement->mode) }} · Remise : {{ $encaissement->remise }} FCFA</p>
            <p class="total">TOTAL ENCAISSÉ : {{ $encaissement->montant }} FCFA</p>
            @if ($encaissement->montant_recu !== null)
                <p>ESPÈCES REÇUES : {{ $encaissement->montant_recu }} FCFA</p>
                <p><strong>MONNAIE RENDUE : {{ $encaissement->monnaie_rendue }} FCFA</strong></p>
            @endif
        </article>
    @endforeach
    </main>
<script nonce="{{ $printNonce }}" src="/network-printing.js"></script>
<script nonce="{{ $printNonce }}">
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
    document.getElementById('print-receipt').addEventListener('click', requestPrint);
    window.addEventListener('load', requestPrint, { once: true });
</script>
</body>
</html>
