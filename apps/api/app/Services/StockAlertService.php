<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Article;
use App\Models\User;
use App\Notifications\StockThresholdNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class StockAlertService
{
    public static function level(Article $article): ?string
    {
        if (! $article->active || $article->stock === null || $article->stock > $article->stock_threshold) {
            return null;
        }

        return $article->stock <= 0 ? 'out' : 'low';
    }

    /** @return array{queued: int, failed: int} */
    public function scan(): array
    {
        $result = ['queued' => 0, 'failed' => 0];
        if (config('sync.mode') === 'replica') {
            return $result;
        }
        $admins      = User::role('admin')->where('active', true)->whereNotNull('email')->where('email', '<>', '')->get(['id', 'email']);
        $lowArticles = Article::query()->where('active', true)->whereNotNull('stock')->whereColumn('stock', '<=', 'stock_threshold');
        DB::table('stock_alert_deliveries')->whereNotIn('article_id', (clone $lowArticles)->select('id'))->delete();

        $lowArticles->select('id')->chunkById(100, function ($articles) use ($admins, &$result): void {
            foreach ($articles as $candidate) {
                $pending = DB::transaction(function () use ($candidate, $admins): array {
                    $article = Article::query()->whereKey($candidate->id)->lockForUpdate()->first();
                    if (! $article) {
                        return [];
                    }
                    $level = self::level($article);
                    if ($level === null) {
                        return [];
                    }
                    $pending = [];
                    foreach ($admins as $admin) {
                        $query     = DB::table('stock_alert_deliveries')->where('article_id', $article->id)->where('user_id', $admin->id);
                        $delivery  = (clone $query)->first();
                        $sameLevel = $delivery && $delivery->level === $level;
                        if ($sameLevel && ($delivery->notified_at !== null || ($delivery->queued_at !== null && $delivery->queued_at > now()->subHour()->toDateTimeString()))) {
                            continue;
                        }
                        $token  = $sameLevel ? $delivery->token : (string) Str::uuid();
                        $values = ['token' => $token, 'level' => $level, 'queued_at' => now(), 'notified_at' => null, 'updated_at' => now()];
                        if ($delivery) {
                            $query->update($values);
                        } else {
                            DB::table('stock_alert_deliveries')->insert([...$values, 'article_id' => $article->id, 'user_id' => $admin->id, 'created_at' => now()]);
                        }
                        $pending[] = [$admin, new StockThresholdNotification($article->id, $admin->id, $token, $level, [
                            'name' => $article->name, 'stock' => $article->stock, 'threshold' => $article->stock_threshold,
                            'unit' => $article->unit, 'detected_at' => now()->toDateTimeString(),
                        ])];
                    }

                    return $pending;
                });
                foreach ($pending as [$admin, $notification]) {
                    try {
                        $admin->notify($notification);
                        $result['queued']++;
                    } catch (Throwable $exception) {
                        DB::table('stock_alert_deliveries')->where('token', $notification->token)->whereNull('notified_at')->update(['queued_at' => null]);
                        report($exception);
                        $result['failed']++;
                    }
                }
            }
        });

        return $result;
    }
}
