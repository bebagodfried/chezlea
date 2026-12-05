<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Article;
use App\Models\EvenementAudit;
use App\Models\MouvementStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    /** @param array{cle_idempotence: string, nature: string, quantite: int|string, stock_attendu: int|string|null, motif: string} $data */
    public function adjust(int $articleId, int $userId, array $data): MouvementStock
    {
        return DB::transaction(function () use ($articleId, $userId, $data): MouvementStock {
            $article  = Article::query()->whereKey($articleId)->lockForUpdate()->firstOrFail();
            $existing = MouvementStock::query()->where('uuid', $data['cle_idempotence'])->first();
            if ($existing) {
                if ((int) $existing->article_id !== $articleId || (int) $existing->user_id !== $userId || $existing->nature !== $data['nature'] || $existing->motif !== $data['motif'] || (int) $existing->quantite !== (int) $data['quantite'] || ($existing->stock_avant === null ? null : (int) $existing->stock_avant) !== (isset($data['stock_attendu']) ? (int) $data['stock_attendu'] : null)) {
                    throw ValidationException::withMessages(['cle_idempotence' => 'Cette clé a déjà été utilisée pour un autre mouvement.']);
                }

                return $existing;
            }
            $before   = $article->stock;
            $quantity = (int) $data['quantite'];
            $nature   = $data['nature'];
            if (($nature === 'initial') !== ($before === null)) {
                throw ValidationException::withMessages(['nature' => $before === null ? 'Initialisez le stock de cet article.' : 'Le stock est déjà suivi. Utilisez un inventaire pour le corriger.']);
            }
            if ($before !== (isset($data['stock_attendu']) ? (int) $data['stock_attendu'] : null)) {
                throw ValidationException::withMessages(['stock_attendu' => 'Le stock a changé. Actualisez la page avant de recommencer.']);
            }
            if (in_array($nature, ['entree', 'sortie'], true) && $quantity === 0) {
                throw ValidationException::withMessages(['quantite' => 'La quantité doit être supérieure à zéro.']);
            }
            $after = match ($nature) {
                'entree' => $before + $quantity,
                'sortie' => $before - $quantity,
                default  => $quantity,
            };
            if ($after < 0 || $after > 1000000000) {
                throw ValidationException::withMessages(['quantite' => 'Le mouvement dépasse le stock disponible ou la capacité maximale.']);
            }
            $article->update(['stock' => $after]);
            $movement = MouvementStock::query()->create(['uuid' => $data['cle_idempotence'], 'article_id' => $articleId, 'user_id' => $userId, 'nature' => $nature, 'quantite' => $quantity, 'stock_avant' => $before, 'stock_apres' => $after, 'motif' => $data['motif'], 'survenu_le' => now()]);
            EvenementAudit::query()->create(['user_id' => $userId, 'action' => 'stock.ajuste', 'objet_type' => 'article', 'objet_uuid' => $article->uuid, 'avant' => ['stock' => $before], 'apres' => ['article_id' => $articleId, 'stock' => $after], 'motif' => $data['motif'], 'survenu_le' => now()]);
            SyncOutbox::record('stock.ajuste', $movement, ['article_id' => $articleId, 'stock_avant' => $before, 'stock_apres' => $after]);

            return $movement;
        });
    }
}
