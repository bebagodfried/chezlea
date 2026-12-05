<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Paiement;
use App\Support\Montant;
use Illuminate\Http\Request;

class CorrectionResource extends OrderResource
{
    public function toArray(Request $request): array
    {
        return [...parent::toArray($request),
            'payments' => $this->paiements->where('nature', 'encaissement')->map(fn (Paiement $payment): array => [
                'id'          => $payment->id, 'uuid' => $payment->uuid, 'mode' => $payment->mode, 'montant' => $payment->montant,
                'disponible'  => Montant::decimal(max(0, Montant::centimes((string) $payment->montant) - (int) ($payment->montant_rembourse_centimes ?? 0))),
                'encaisse_le' => $payment->encaisse_le?->toISOString(),
            ])->values(),
            'cancellations' => $this->annulations->map(fn ($event): array => ['id' => $event->id, 'uuid' => $event->uuid, 'montant' => $event->montant, 'motif' => $event->motif, 'restituer_stock' => $event->restituer_stock, 'details' => $event->details, 'annule_le' => $event->annule_le?->toISOString()])->values(),
            'refunds'       => $this->remboursements->map(fn ($event): array => ['id' => $event->id, 'uuid' => $event->uuid, 'montant' => $event->montant, 'mode' => $event->mode, 'paiement_id' => $event->paiement_id, 'motif' => $event->motif, 'encaisse_le' => $event->encaisse_le?->toISOString()])->values(),
        ];
    }
}
