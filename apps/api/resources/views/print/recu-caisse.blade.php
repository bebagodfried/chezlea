<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Reçu de règlement</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 12px; color: #111; margin: 16px; }
        .copy { page-break-after: always; border: 1px dashed #999; padding: 12px; margin-bottom: 16px; }
        .copy:last-child { page-break-after: auto; }
        h1,h2,h3,p { margin: 0 0 6px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #444; padding: 4px; text-align: left; font-size: 11px; }
        .muted { color: #555; font-size: 11px; }
        .total { margin-top: 8px; font-size: 13px; font-weight: bold; }
        .head { display:flex; justify-content:space-between; gap:8px; }
        @media print { .no-print { display:none; } body { margin: 0; } .copy { border: none; margin: 0; padding: 0; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom:10px;">
        <button type="button" id="print-receipt">Imprimer / Enregistrer en PDF</button>
        <span class="muted">Fallback PDF : utilisez l’impression du navigateur si aucune imprimante thermique n’est configurée.</span>
    </div>
    @foreach($copies as $copy)
        <div class="copy">
            <div class="head">
                <div>
                    <h2>Chez Léa</h2>
                    <p class="muted">RESTAURANT</p>
                </div>
                <div style="text-align:right;">
                    <h3>REÇU DE RÈGLEMENT</h3>
                    <p><strong>{{ $copy['label'] }}</strong></p>
                </div>
            </div>
            <p>N° {{ $encaissement->uuid }}</p>
            <p>Date : {{ $encaissement->encaisse_le?->format('d/m/Y H:i') ?? $date }}</p>
            <p>Caissier : {{ $cashier?->username ?? '-' }} · Session caisse : {{ $encaissement->session_caisse_id }}</p>
            <p>Mode : {{ $encaissement->mode }} · Remise : {{ $encaissement->remise }} FCFA</p>
            <table>
                <thead><tr><th>Commande</th><th>Total initial</th><th>Annulé</th><th>Remise</th><th>Encaissé</th><th>Solde</th></tr></thead>
                <tbody>
                    @foreach($details as $line)
                        <tr>
                            <td>{{ $line['order_uuid'] ?? $line['order_id'] }}</td>
                            <td>{{ $line['total'] ?? '' }}</td>
                            <td>{{ $line['annule'] ?? '0.00' }}</td>
                            <td>{{ $line['remise'] ?? '0.00' }}</td>
                            <td>{{ $line['montant'] ?? '' }}</td>
                            <td>{{ $line['solde'] ?? '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="total">TOTAL ENCAISSÉ : {{ $encaissement->montant }} FCFA</p>
            @if($encaissement->montant_recu !== null)
                <p>ESPÈCES REÇUES : {{ $encaissement->montant_recu }} FCFA</p>
                <p class="total">MONNAIE RENDUE : {{ $encaissement->monnaie_rendue }} FCFA</p>
            @endif
            <p class="muted">Document de caisse. Distinct du bon cuisine.</p>
        </div>
    @endforeach
<script nonce="{{ $printNonce }}">
    document.getElementById('print-receipt').addEventListener('click', function () { window.print(); });
    window.addEventListener('load', function () { window.print(); }, { once: true });
</script>
</body>
</html>
