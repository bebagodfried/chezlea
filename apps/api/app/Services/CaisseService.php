<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Decaissement;
use App\Models\EvenementAudit;
use App\Models\SessionCaisse;
use App\Models\User;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CaisseService
{
    public function ouvrir(int $userId, string $fond, string $date): SessionCaisse
    {
        $actor = User::query()->findOrFail($userId);
        throw_unless($actor->canOperateCash(), \Illuminate\Auth\Access\AuthorizationException::class);
        Gate::forUser($actor)->authorize('cash.manage');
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
        $actor = User::query()->findOrFail($userId);
        throw_unless($actor->canOperateCash(), \Illuminate\Auth\Access\AuthorizationException::class);
        Gate::forUser($actor)->authorize('cash.manage');
        $session = SessionCaisse::query()->whereKey($sessionId)->lockForUpdate()->first();
        if (! $session instanceof SessionCaisse || $session->getAttribute('user_id') !== $userId || $session->getAttribute('cloturee_le') !== null) {
            throw ValidationException::withMessages(['session_caisse_id' => 'Ouvrez votre caisse avant d’encaisser.']);
        }

        return $session;
    }

    public function attendu(SessionCaisse $session): int
    {
        return Montant::centimes($this->bilan($session)['attendu']);
    }

    /** @return array<string, mixed> */
    public function bilan(SessionCaisse $session): array
    {
        $modes = [];
        foreach (DB::table('paiements')->where('session_caisse_id', $session->id)->get() as $payment) {
            $modes[$payment->mode] ??= ['encaissements' => 0, 'remboursements' => 0];
            $field = $payment->nature === 'remboursement' ? 'remboursements' : 'encaissements';
            $modes[$payment->mode][$field] += Montant::centimes((string) $payment->montant);
        }
        $cashIn  = $modes['especes']['encaissements'] ?? 0;
        $refunds = $modes['especes']['remboursements'] ?? 0;
        $out     = (int) Decaissement::query()->where('session_caisse_id', $session->id)->sum(DB::raw('ROUND(montant * 100)'));
        $fund    = Montant::centimes((string) $session->fond_initial);

        return [
            'fond_initial'           => Montant::decimal($fund), 'encaissements_especes' => Montant::decimal($cashIn),
            'remboursements_especes' => Montant::decimal($refunds), 'decaissements' => Montant::decimal($out),
            'attendu'                => Montant::decimal($fund + $cashIn - $refunds - $out),
            'modes'                  => array_map(fn (array $row): array => ['encaissements' => Montant::decimal($row['encaissements']), 'remboursements' => Montant::decimal($row['remboursements']), 'net' => Montant::decimal($row['encaissements'] - $row['remboursements'])], $modes),
        ];
    }

    public function cloturer(int $sessionId, int $userId, string $counted, ?string $motif): SessionCaisse
    {
        return DB::transaction(function () use ($sessionId, $userId, $counted, $motif): SessionCaisse {
            $session         = $this->verrouiller($sessionId, $userId);
            $bilan           = $this->bilan($session);
            $expected        = Montant::centimes($bilan['attendu']);
            $countedCentimes = Montant::centimes($counted);
            $difference      = $countedCentimes - $expected;
            if ($difference !== 0 && blank($motif)) {
                throw ValidationException::withMessages(['motif_ecart' => 'Le motif est obligatoire quand il y a un écart.']);
            }
            $session->forceFill([
                'montant_compte'  => $counted,
                'montant_attendu' => Montant::decimal($expected),
                'bilan_cloture'   => $bilan,
                'ecart'           => Montant::decimal($difference),
                'cloturee_le'     => now(),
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
