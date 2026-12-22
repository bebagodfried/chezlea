<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ticket Chez Léa</title>
    <style nonce="{{ $nonce }}">
        * { box-sizing: border-box; }
        body { margin: 0; color: #111; background: #f4f4f5; font: 13px monospace; }
        main { width: 80mm; max-width: 100%; margin: 24px auto; }
        article { padding: 5mm; margin-bottom: 24px; background: #fff; overflow-wrap: anywhere; }
        .brand-header { display: flex; align-items: center; gap: 3mm; margin: 0 0 3mm; }
        .brand-header img { width: 20mm; height: 20mm; object-fit: contain; flex: 0 0 auto; }
        .brand-lines { flex: 1; text-align: right; font-size: 9px; line-height: 1.45; }
        p { margin: 0 0 4px; }
        .brand { font-size: 23px; font-weight: 700; line-height: 1.65; text-align: center; }
        .heading { font-size: 16px; font-weight: 700; line-height: 1.65; }
        .normal { font-size: 13px; line-height: 1.65; }
        .small { font-size: 11px; line-height: 1.65; }
        .bold { font-weight: 700; }
        .align-left { text-align: left; }
        .align-center { text-align: center; }
        .align-right { text-align: right; }
        .rule { border-top: 1px dashed #888; margin: 7px 0 10px; }
        .columns { display: flex; justify-content: space-between; gap: 3mm; margin: 0 0 5px; }
        .columns span:last-child { text-align: right; }
        .item { display: grid; grid-template-columns: auto 1fr auto; gap: 2mm; border-top: 1px dashed #888; padding: 4px 0; break-inside: avoid; font-size: 16px; font-weight: 700; line-height: 20px; }
        .item-total { font-size: 14px; text-align: right; }
        .description { margin: 0 0 5px; font-size: 11px; }
        table { width: 100%; margin: 3px 0; border-collapse: collapse; table-layout: fixed; }
        th, td { padding: 3px 2px; border: 1px solid #aaa; text-align: right; vertical-align: top; font-size: 11px; overflow-wrap: anywhere; white-space: pre-wrap; }
        th:first-child, td:first-child, th:nth-child(2), td:nth-child(2) { text-align: left; }
        .total { border-top: 1px solid; padding-top: 10px; font-weight: 700; }
        .cut-mark { display: flex; justify-content: space-between; border-top: 1px dashed #111; margin-top: 6mm; padding-top: 2mm; font-size: 10px; }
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
            @foreach ($document['layout']['blocks'] as $block)
                @switch($block['type'])
                    @case('brand_header')
                        <header class="brand-header">
                            <img src="{{ $block['logo'] }}" alt="Chez Léa">
                            <div class="brand-lines">@foreach ($block['lines'] as $line)<div>{{ $line }}</div>@endforeach</div>
                        </header>
                        @break
                    @case('rule')
                        <div class="rule" aria-hidden="true"></div>
                        @break
                    @case('text')
                        @php($size = $block['size'] ?? 'normal')
                        <p class="{{ $size }} {{ !empty($block['bold']) ? 'bold' : '' }} align-{{ $block['align'] ?? 'left' }}">{{ $block['text'] }}</p>
                        @break
                    @case('columns')
                        <p class="columns {{ $block['size'] ?? 'normal' }} {{ !empty($block['bold']) ? 'bold' : '' }}"><span>{{ $block['left'] }}</span><span>{{ $block['right'] }}</span></p>
                        @break
                    @case('item')
                        <div class="item"><span>{{ $block['quantity'] }} ×</span><span>{{ $block['name'] }}</span>@if(!empty($block['total']))<span class="item-total">{{ $block['total'] }}</span>@endif</div>
                        @break
                    @case('table_row')
                        <table>
                            <colgroup><col style="width:12%"><col style="width:42%"><col style="width:23%"><col style="width:23%"></colgroup>
                            @if (!empty($block['bold']))<thead><tr>@foreach ($block['cells'] as $cell)<th>{{ $cell }}</th>@endforeach</tr></thead>
                            @else<tbody><tr>@foreach ($block['cells'] as $cell)<td>{{ $cell }}</td>@endforeach</tr></tbody>@endif
                        </table>
                        @break
                @endswitch
            @endforeach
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
