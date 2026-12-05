<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Article;
use App\Models\EvenementAudit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ArticleService
{
    public function __construct(private InventoryService $inventory) {}

    /** @param array{name: string, price: int|string, familly_id: int|string, description?: string|null, tag?: string|null, destockable?: bool|int|string, stock_initial?: int|string, image?: UploadedFile|null} $data */
    public function create(array $data, int $userId): Article
    {
        $photo = $data['image'] ?? null;
        $path  = null;
        try {
            if ($photo instanceof UploadedFile) {
                $path = $photo->store('articles', 'local');
                if ($path === false) {
                    throw new RuntimeException('Impossible d’enregistrer la photo.');
                }
            }

            return DB::transaction(function () use ($data, $userId, $path): Article {
                $article = Article::query()->create([...Arr::except($data, ['destockable', 'stock_initial', 'image']), 'image' => $path]);
                if ((bool) ($data['destockable'] ?? false)) {
                    $this->inventory->adjust((int) $article->id, $userId, [
                        'cle_idempotence' => (string) Str::uuid(),
                        'nature'          => 'initial',
                        'quantite'        => (int) $data['stock_initial'],
                        'stock_attendu'   => null,
                        'motif'           => 'Stock initial à la création de l’article',
                    ]);
                    $article->refresh();
                }

                EvenementAudit::query()->create(['user_id' => $userId, 'action' => 'article.cree', 'objet_type' => 'article', 'objet_uuid' => $article->uuid, 'apres' => SyncSnapshot::capture($article), 'survenu_le' => now()]);
                SyncOutbox::record('article.created', $article, [], $userId);

                return $article->load('familly');
            });
        } catch (Throwable $exception) {
            if (is_string($path)) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
    }

    /** @param array<string, mixed> $data */
    public function update(int $articleId, array $data, int $userId): Article
    {
        $path     = null;
        $obsolete = null;
        try {
            if (($data['image'] ?? null) instanceof UploadedFile) {
                $path = $data['image']->store('articles', 'local');
                if ($path === false) {
                    throw new RuntimeException('Impossible d’enregistrer la photo.');
                }
            }
            $updated = DB::transaction(function () use ($articleId, $data, $userId, $path, &$obsolete): Article {
                $article    = Article::query()->whereKey($articleId)->lockForUpdate()->firstOrFail();
                $before     = $article->only(['id', 'name', 'price', 'familly_id', 'description', 'tag', 'image', 'stock', 'active', 'unit', 'stock_threshold']);
                $attributes = Arr::only($data, ['name', 'price', 'familly_id', 'description', 'tag', 'active', 'unit', 'stock_threshold']);
                if ($path !== null || (bool) ($data['remove_image'] ?? false)) {
                    $obsolete            = $article->image;
                    $attributes['image'] = $path;
                }
                $article->fill($attributes)->save();
                if ((bool) ($data['destockable'] ?? false) && array_key_exists('stock_initial', $data)) {
                    if ($article->hasStock()) {
                        throw ValidationException::withMessages(['stock_initial' => 'Le stock est déjà suivi. Ajustez-le depuis l’inventaire.']);
                    }
                    $this->inventory->adjust((int) $article->id, $userId, [
                        'cle_idempotence' => (string) Str::uuid(), 'nature' => 'initial',
                        'quantite'        => (int) $data['stock_initial'], 'stock_attendu' => null,
                        'motif'           => 'Stock initial à la modification de l’article',
                    ]);
                    $article->refresh();
                }
                $after = $article->only(array_keys($before));
                if ($before !== $after) {
                    EvenementAudit::query()->create(['user_id' => $userId, 'action' => 'article.modifie', 'objet_type' => 'article', 'objet_uuid' => $article->uuid, 'avant' => $before, 'apres' => $after, 'survenu_le' => now()]);
                    SyncOutbox::record('article.updated', $article, $after, $userId);
                }

                return $article->load('familly');
            });
        } catch (Throwable $exception) {
            if (is_string($path)) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
        if (is_string($obsolete) && $obsolete !== $path && preg_match('/\Aarticles\/[a-zA-Z0-9]+\.(?:jpg|jpeg|png|webp)\z/', $obsolete)) {
            Storage::disk('local')->delete($obsolete);
        }

        return $updated;
    }
}
