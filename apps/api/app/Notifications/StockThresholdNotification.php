<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Article;
use App\Models\User;
use App\Services\StockAlertService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class StockThresholdNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    /** @param array{name: string, stock: int, threshold: int, unit: string, detected_at: string} $details */
    public function __construct(public int $articleId, public int $userId, public string $token, public string $level, public array $details)
    {
        $this->afterCommit();
        $this->locale('fr');
        $this->onQueue('stock-alerts');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 1800];
    }

    /** @return list<WithoutOverlapping> */
    public function middleware(object $notifiable, string $channel): array
    {
        return [(new WithoutOverlapping('stock-alert-' . $this->articleId . '-' . $this->userId))->shared()->releaseAfter(30)->expireAfter(90)];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        if (config('sync.mode') === 'replica' || $channel !== 'mail' || (int) $notifiable->id !== $this->userId) {
            return false;
        }
        if (! User::role('admin')->whereKey($this->userId)->where('active', true)->exists()) {
            return false;
        }
        $article = Article::query()->find($this->articleId);

        return $article && StockAlertService::level($article) === $this->level
            && DB::table('stock_alert_deliveries')->where('token', $this->token)->whereNull('notified_at')->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $title = $this->level === 'out' ? 'Rupture de stock' : 'Seuil d’alerte de stock atteint';

        return (new MailMessage)->subject($title . ' — ' . $this->details['name'])
            ->greeting('Bonjour,')->line($title . '.')
            ->line('Article : ' . $this->details['name'])
            ->line('Stock au moment de l’alerte : ' . $this->details['stock'] . ' ' . $this->details['unit'])
            ->line('Seuil configuré : ' . $this->details['threshold'] . ' ' . $this->details['unit'])
            ->line('Détecté le ' . $this->details['detected_at'] . ' (' . config('app.timezone') . ').')
            ->line('Consultez l’inventaire pour vérifier le stock et organiser le réapprovisionnement.');
    }

    public function afterSending(object $notifiable, string $channel, mixed $response): void
    {
        if ($channel === 'mail') {
            DB::table('stock_alert_deliveries')->where('token', $this->token)->update(['notified_at' => now(), 'updated_at' => now()]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Échec de notification de stock. Nouvelle tentative au prochain cycle de reprise.', ['article_id' => $this->articleId, 'user_id' => $this->userId, 'token' => $this->token, 'error' => $exception?->getMessage()]);
    }
}
