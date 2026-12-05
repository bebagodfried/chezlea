<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Annulation;
use App\Models\Article;
use App\Models\BonPreparation;
use App\Models\Decaissement;
use App\Models\Encaissement;
use App\Models\EvenementAudit;
use App\Models\Familly;
use App\Models\Impression;
use App\Models\MouvementStock;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Paiement;
use App\Models\Remboursement;
use App\Models\SessionCaisse;
use App\Models\Table;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use LogicException;

class SyncSnapshot
{
    /** @return array<string, mixed> */
    private static function attributes(Model $model): array
    {
        $fields = match (true) {
            $model instanceof User           => ['firstname', 'lastname', 'username', 'active', 'deleted_at'],
            $model instanceof Article        => ['name', 'price', 'familly_id', 'description', 'image', 'tag', 'stock', 'active', 'unit', 'stock_threshold'],
            $model instanceof Familly        => ['name', 'description', 'active'],
            $model instanceof Table          => ['label', 'description', 'active'],
            $model instanceof Order          => ['table_id', 'server_id', 'type', 'status', 'total', 'remise', 'commentaire', 'date_validation', 'cle_idempotence'],
            $model instanceof OrderItem      => ['order_id', 'article_id', 'quantity', 'price', 'status', 'bon_preparation_id', 'designation', 'commentaire', 'annulation_id', 'annule_le'],
            $model instanceof SessionCaisse  => ['user_id', 'date_operationnelle', 'ouverte_le', 'cloturee_le', 'fond_initial', 'montant_compte', 'ecart', 'montant_attendu', 'bilan_cloture'],
            $model instanceof Encaissement   => ['session_caisse_id', 'user_id', 'montant', 'remise', 'mode', 'order_ids', 'details', 'encaisse_le', 'cle_idempotence', 'montant_recu', 'monnaie_rendue'],
            $model instanceof Paiement       => ['order_id', 'session_caisse_id', 'encaissement_id', 'user_id', 'montant', 'mode', 'nature', 'encaisse_le', 'paiement_origine_id', 'remboursement_id'],
            $model instanceof MouvementStock => ['article_id', 'user_id', 'order_item_id', 'nature', 'quantite', 'stock_avant', 'stock_apres', 'motif', 'survenu_le'],
            $model instanceof Annulation     => ['order_id', 'user_id', 'motif', 'restituer_stock', 'brut', 'remise', 'montant', 'details', 'annule_le'],
            $model instanceof Remboursement  => ['paiement_id', 'order_id', 'session_caisse_id', 'user_id', 'montant', 'mode', 'motif', 'encaisse_le'],
            $model instanceof Decaissement   => ['session_caisse_id', 'user_id', 'montant', 'categorie', 'reference', 'motif', 'survenu_le'],
            $model instanceof EvenementAudit => ['user_id', 'action', 'objet_type', 'objet_uuid', 'avant', 'apres', 'motif', 'survenu_le'],
            $model instanceof BonPreparation => ['order_id', 'user_id', 'numero', 'status', 'commentaire', 'emise_le', 'preparee_le', 'prete_le', 'servie_le'],
            $model instanceof Impression     => ['order_id', 'encaissement_id', 'user_id', 'type', 'impression_origine_id', 'statut', 'tentatives', 'bon_preparation_id', 'cle_idempotence'],
            default                          => throw new LogicException('Ce modèle ne possède pas de contrat de synchronisation.'),
        };
        $data = Arr::only($model->attributesToArray(), [...$fields, 'id', 'uuid', 'created_at', 'updated_at']);

        return $data;
    }

    /** @return array<string, mixed> */
    public static function capture(Model $model): array
    {
        $data = self::attributes($model);
        if ($model instanceof BonPreparation) {
            $data['items'] = $model->items()->orderBy('id')->get()->map(fn (OrderItem $item): array => self::attributes($item))->all();
        }
        if ($model instanceof Order) {
            $data['annulations']     = $model->annulations()->get()->map(fn (Annulation $event): array => self::attributes($event))->all();
            $data['preparations']    = $model->preparations()->get()->map(fn (BonPreparation $batch): array => self::attributes($batch))->all();
            $data['payments']        = $model->paiements()->orderBy('id')->get()->map(fn (Paiement $payment): array => self::attributes($payment))->all();
            $data['items']           = $model->orderItems()->orderBy('id')->get()->map(fn (OrderItem $item): array => self::attributes($item))->all();
            $data['stock_movements'] = MouvementStock::query()->whereIn('order_item_id', array_column($data['items'], 'id'))->orderBy('id')->get()->map(fn (MouvementStock $movement): array => self::attributes($movement))->all();
        }
        if ($model instanceof Encaissement) {
            $data['payments'] = Paiement::query()->where('encaissement_id', $model->getKey())->orderBy('id')->get()->map(fn (Paiement $payment): array => self::attributes($payment))->all();
        }

        $references = [];
        self::collectReferences($data, $references);
        $uuids = [];
        foreach ($references as $table => $ids) {
            $uuids[$table] = DB::table($table)->whereIn('id', array_values(array_unique($ids)))->pluck('uuid', 'id')->all();
        }

        return self::attachReferences($data, $uuids);
    }

    /** @var array<string, string> */
    private const REFERENCES = [
        'paiement_id'        => 'paiements', 'paiement_origine_id' => 'paiements', 'remboursement_id' => 'remboursements', 'annulation_id' => 'annulations',
        'bon_preparation_id' => 'bons_preparation',
        'table_id'           => 'tables', 'server_id' => 'users', 'user_id' => 'users',
        'familly_id'         => 'famillies', 'article_id' => 'articles', 'order_id' => 'orders',
        'order_item_id'      => 'order_items', 'session_caisse_id' => 'sessions_caisse',
        'encaissement_id'    => 'encaissements', 'impression_origine_id' => 'impressions',
    ];

    /**
     * @param array<mixed> $data
     * @param array<string, list<int>> $references
     */
    private static function collectReferences(array $data, array &$references): void
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                if ($key === 'order_ids') {
                    foreach ($value as $id) {
                        $references['orders'][] = (int) $id;
                    }
                } else {
                    self::collectReferences($value, $references);
                }
            } elseif (isset(self::REFERENCES[$key]) && $value !== null) {
                $references[self::REFERENCES[$key]][] = (int) $value;
            }
        }
    }

    /**
     * @param array<mixed> $data
     * @param array<string, array<int, string>> $uuids
     *
     * @return array<mixed>
     */
    private static function attachReferences(array $data, array $uuids): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                if ($key === 'order_ids') {
                    $data['order_uuids'] = array_map(fn (int $id): ?string => $uuids['orders'][$id] ?? null, $value);
                } else {
                    $data[$key] = self::attachReferences($value, $uuids);
                }
            } elseif (isset(self::REFERENCES[$key])) {
                $data[substr($key, 0, -3) . '_uuid'] = $value === null ? null : ($uuids[self::REFERENCES[$key]][$value] ?? null);
            }
        }

        return $data;
    }
}
