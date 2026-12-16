<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rapport de caisse</title>
    <style>
        * { box-sizing: border-box; }
        body { font: 12px DejaVu Sans, Arial, sans-serif; color: #111; background: #f4f4f5; margin: 0; }
        main { max-width: 80mm; margin: 24px auto; }
        .copy { padding: 5mm; margin-bottom: 24px; background: white; overflow-wrap: anywhere; }
        h1, h2, p { margin: 0 0 7px; } h1 { font-size: 18px; } h2 { font-size: 15px; }
        header { text-align: center; margin-bottom: 10px; }
        .brand-header { display: flex; align-items: center; gap: 3mm; margin-bottom: 3mm; }
        .brand-header img { width: 18mm; height: 18mm; object-fit: contain; flex-shrink: 0; }
        .fiscal { flex: 1; text-align: right; font-size: 9px; line-height: 1.45; }
        .block { border-top: 1px dashed #888; padding: 8px 0; }
        table { width: 100%; border-collapse: collapse; margin: 6px 0; table-layout: fixed; }
        th, td { text-align: left; vertical-align: top; padding: 3px 2px; font-size: 10px; border-bottom: 1px dotted #ddd; }
        .right { text-align: right; }
        .muted { font-size: 10px; color: #444; }
        .total { border-top: 1px solid #111; padding-top: 8px; font-weight: bold; }
        .no-print { padding: 16px; text-align: center; }
        @page { size: 80mm auto; margin: 0; }
        @media print { .no-print { display: none; } body { background: white; } main { margin: 0; } .copy { margin: 0; } }
    </style>
</head>
<body data-print-transport="{{ $networkPrinting ? 'network' : 'browser' }}" data-print-document="{{ json_encode($networkDocument) }}">
    <div class="no-print">
        <button type="button" id="print-report">Imprimer / Enregistrer en PDF</button>
        <p class="muted">Rapport de clôture de caisse.</p>
        <p id="print-error" role="alert" hidden></p>
    </div>
    <main>
        <article class="copy">
            <header>
                @php($branding = \App\Support\ReceiptBranding::details())
                <div class="brand-header">
                    <img src="{{ $branding['logo'] }}" alt="Chez Léa">
                    <div class="fiscal">@foreach($branding['lines'] as $info)<div>{{ $info }}</div>@endforeach</div>
                </div>
                <h2>RAPPORT DE CAISSE</h2>
            </header>
            <p><strong>Session #{{ $session->id }}</strong></p>
            <p class="muted">Caissier : {{ $cashier?->username ?? '-' }}<br>
            Date opérationnelle : {{ $session->date_operationnelle?->format('d/m/Y') ?? '-' }}<br>
            Ouverture : {{ $session->ouverte_le?->format('d/m/Y H:i') ?? '-' }}<br>
            Clôture : {{ $session->cloturee_le?->format('d/m/Y H:i') ?? 'EN COURS' }}</p>

            <section class="block">
                <p><strong>Fond initial :</strong> {{ $session->fond_initial }} FCFA</p>
            </section>

            <section class="block">
                <p><strong>Encaissements</strong></p>
                @if ($encaissements->isEmpty())
                    <p class="muted">Aucun encaissement.</p>
                @else
                    <table>
                        <tbody>
                        @foreach ($encaissements as $e)
                            <tr>
                                <td>{{ $e->encaisse_le?->format('H:i') }} #{{ $e->id }}<br><span class="muted">{{ \App\Support\PaymentMode::label($e->mode) }} · Cmd {{ implode(',', $e->order_ids ?? []) }}</span></td>
                                <td class="right">{{ $e->montant }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            <section class="block">
                <p><strong>Décaissements</strong></p>
                @if ($decaissements->isEmpty())
                    <p class="muted">Aucun décaissement.</p>
                @else
                    <table>
                        <tbody>
                        @foreach ($decaissements as $d)
                            <tr>
                                <td>{{ $d->survenu_le?->format('H:i') }}<br><span class="muted">{{ $d->motif ?? '-' }}</span></td>
                                <td class="right">{{ $d->montant }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            <section class="block">
                <p><strong>Remboursements</strong></p>
                @if ($remboursements->isEmpty())
                    <p class="muted">Aucun remboursement.</p>
                @else
                    <table>
                        <tbody>
                        @foreach ($remboursements as $r)
                            <tr>
                                <td>{{ $r->encaisse_le?->format('H:i') }}<br><span class="muted">{{ $r->motif ?? '-' }}</span></td>
                                <td class="right">{{ $r->montant }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            <section class="block">
                <p><strong>Bilan</strong></p>
                <table>
                    <tbody>
                        <tr><td>Encaissements espèces</td><td class="right">{{ $bilan['encaissements_especes'] ?? '0.00' }}</td></tr>
                        <tr><td>Remboursements espèces</td><td class="right">{{ $bilan['remboursements_especes'] ?? '0.00' }}</td></tr>
                        <tr><td>Décaissements</td><td class="right">{{ $bilan['decaissements'] ?? '0.00' }}</td></tr>
                        <tr><td><strong>Espèces attendues</strong></td><td class="right"><strong>{{ $bilan['attendu'] ?? $session->montant_attendu ?? '0.00' }}</strong></td></tr>
                        <tr><td>Montant compté</td><td class="right">{{ $session->montant_compte ?? '-' }}</td></tr>
                        <tr><td><strong>Écart</strong></td><td class="right"><strong>{{ $session->ecart ?? '-' }}</strong></td></tr>
                    </tbody>
                </table>
                @if ($motif)
                    <p><strong>Motif écart :</strong> {{ $motif }}</p>
                @endif
                @if (!empty($bilan['modes']))
                    <p class="muted" style="margin-top:8px"><strong>Détail par mode</strong></p>
                    <table>
                        <tbody>
                        @foreach ($bilan['modes'] as $mode => $row)
                            <tr>
                                <td>{{ \App\Support\PaymentMode::label($mode) }}</td>
                                <td class="right">{{ $row['net'] ?? '0.00' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            <p class="muted" style="margin-top:10px;text-align:center;">Édité le {{ now()->format('d/m/Y H:i') }}</p>
        </article>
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
    document.getElementById('print-report').addEventListener('click', requestPrint);
    window.addEventListener('load', requestPrint, { once: true });
</script>
</body>
</html>
