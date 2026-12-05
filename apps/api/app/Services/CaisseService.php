<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EvenementAudit;
use App\Models\SessionCaisse;
use App\Models\User;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CaisseService
{
    public function ouvrir(int $userId, string $fond, string $date): SessionCaisse
    {
        /** @var SessionCaisse $result */
        $result = DB::transaction(function () use ($userId, $fond, $date): SessionCaisse {
            User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
            if (SessionCaisse::query()->where('user_id', $userId)->whereNull('cloturee_le')->exists()) {
                throw ValidationException::withMessages(['fond_initial' => 'Vous avez déjà une caisse ouverte.']);
            }
            $session = SessionCaisse::query()->create([
                'user_id'             => $userId,
                'date_operationnelle' => $date,
                'fond_initial'        => $fond,
                'ouverte_le'          => now(),
            ]);
            $this->audit($userId, 'caisse.ouverte', $session, ['fond_initial' => $fond, 'date_operationnelle' => $date]);
            SyncOutbox::record('caisse.ouverte', $session, ['fond_initial' => $fond, 'date_operationnelle' => $date]);

            return $session;
        });

        return $result;
    }

    public function verrouiller(int $sessionId, int $userId): SessionCaisse
    {
        $session = SessionCaisse::query()->whereKey($sessionId)->lockForUpdate()->first();
        if (! $session instanceof SessionCaisse || $session->getAttribute('user_id') !== $userId || $session->getAttribute('cloturee_le') !== null) {
            throw ValidationException::withMessages(['session_caisse_id' => 'Ouvrez votre caisse avant d’encaisser.']);
        }

        return $session;
    }

    public function attendu(SessionCaisse $session): int
    {
        $payments = DB::table('paiements')->where('session_caisse_id', $session->getKey())->where('mode', 'especes')->get();
        $net      = 0;
        foreach ($payments as $payment) {
            /** @var object{montant: numeric-string|int|float, nature: string} $payment */
            $net += ($payment->nature === 'remboursement' ? -1 : 1) * Montant::centimes((string) $payment->montant);
        }

        return Montant::centimes((string) $session->getAttribute('fond_initial')) + $net;
    }

    public function cloturer(int $sessionId, int $userId, string $counted, ?string $motif): SessionCaisse
    {
        return DB::transaction(function () use ($sessionId, $userId, $counted, $motif): SessionCaisse {
            $session         = $this->verrouiller($sessionId, $userId);
            $expected        = $this->attendu($session);
            $countedCentimes = Montant::centimes($counted);
            $difference      = $countedCentimes - $expected;
            if ($difference !== 0 && blank($motif)) {
                throw ValidationException::withMessages(['motif_ecart' => 'Le motif est obligatoire quand il y a un écart.']);
            }
            $session->forceFill([
                'montant_compte' => $counted,
                'ecart'          => Montant::decimal($difference),
                'cloturee_le'    => now(),
            ])->save();
            $this->audit($userId, 'caisse.cloturee', $session, ['attendu' => Montant::decimal($expected), 'montant_compte' => $counted, 'ecart' => Montant::decimal($difference)], $motif);
            SyncOutbox::record('caisse.cloturee', $session, ['attendu' => Montant::decimal($expected), 'montant_compte' => $counted, 'ecart' => Montant::decimal($difference), 'motif_ecart' => $motif]);

            return $session;
        });
    }

    private function audit(int $userId, string $action, SessionCaisse $session, mixed $payload, ?string $motif = null): void
    {
        EvenementAudit::query()->create([
            'user_id'    => $userId,
            'action'     => $action,
            'objet_type' => 'session_caisse',
            'objet_uuid' => $session->getAttribute('uuid'),
            'apres'      => $payload,
            'motif'      => $motif,
            'survenu_le' => now(),
        ]);
    }
}
