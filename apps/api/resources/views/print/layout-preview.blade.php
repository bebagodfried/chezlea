<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ticket Chez Léa</title>
    <style nonce="{{ $nonce }}">
        * { box-sizing: border-box; }
        body { margin: 0; color: #111; background: #f4f4f5; font: 13px sans-serif; }
        main { width: 80mm; max-width: 100%; margin: 24px auto; }
        article { margin-bottom: 24px; background: #fff; }
        article img { display: block; width: 100%; height: auto; }
        nav { padding: 16px; text-align: center; }
        button { padding: 10px 18px; cursor: pointer; }
        @page { size: 80mm auto; margin: 0; }
        @media print { body { background: #fff; } main { margin: 0; } nav { display: none; } article { margin: 0; break-after: page; } article:last-child { break-after: auto; } }
    </style>
</head>
<body data-print-transport="{{ $networkPrinting ? 'network' : 'browser' }}" data-print-document="{{ json_encode($networkDocument) }}">
<nav><button type="button" id="print-documents">Imprimer</button><p id="print-error" role="alert" hidden></p></nav>
<main>
    @foreach ($documents as $document)
        @php($type = $document['type'] === 'reglement_client' ? 'client' : $document['type'])
        <article data-ticket-type="{{ $type }}">
            <img src="{{ $document['preview_image'] }}" alt="Aperçu {{ $type }}">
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
    document.getElementById('print-documents').addEventListener('click', requestPrint);
    window.addEventListener('load', requestPrint, { once: true });
</script>
</body>
</html>
