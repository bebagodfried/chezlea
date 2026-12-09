<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\Familly;
use App\Models\User;
use App\Notifications\StockThresholdNotification;
use App\Services\StockAlertService;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $this->admin = User::factory()->create(['active' => true]);
    $this->admin->assignRole('admin');
    $family        = Familly::query()->create(['name' => 'Boissons']);
    $this->article = Article::query()->create(['name' => 'BEKERS', 'price' => 500, 'familly_id' => $family->id, 'stock' => 3, 'stock_threshold' => 5, 'unit' => 'canette']);
    Notification::fake();
    $this->alerts = app(StockAlertService::class);
});

it('notifies only active non-deleted administrators', function (): void {
    $other = User::factory()->create(['active' => true]);
    $other->assignRole('admin');
    $inactive = User::factory()->create(['active' => false]);
    $inactive->assignRole('admin');
    $deleted = User::factory()->create(['active' => true]);
    $deleted->assignRole('admin');
    $deleted->delete();
    $supervisor = User::factory()->create(['active' => true]);
    $supervisor->assignRole('superviseur');
    expect($this->alerts->scan())->toBe(['queued' => 2, 'failed' => 0]);
    Notification::assertSentTo([$this->admin, $other], StockThresholdNotification::class);
    Notification::assertNotSentTo([$inactive, $deleted, $supervisor], StockThresholdNotification::class);
    expect(DB::table('stock_alert_deliveries')->count())->toBe(2);
});

it('uses each article threshold and excludes untracked inactive and healthy articles', function (?int $stock, int $threshold, bool $active, ?string $level): void {
    $this->article->update(['stock' => $stock, 'stock_threshold' => $threshold, 'active' => $active]);
    expect($this->alerts->scan()['queued'])->toBe($level === null ? 0 : 1);
    if ($level === null) {
        Notification::assertNothingSent();
    } else {
        Notification::assertSentTo($this->admin, StockThresholdNotification::class, fn ($notification): bool => $notification->level === $level);
    }
})->with([
    'above'                => [6, 5, true, null], 'equal' => [5, 5, true, 'low'], 'below' => [1, 5, true, 'low'],
    'empty'                => [0, 5, true, 'out'], 'zero threshold healthy' => [1, 0, true, null],
    'zero threshold empty' => [0, 0, true, 'out'], 'untracked' => [null, 10, true, null], 'inactive' => [0, 5, false, null],
]);

it('does not repeat a pending alert and escalates to rupture without replaying an obsolete notification', function (): void {
    $this->alerts->scan();
    $low = Notification::sent($this->admin, StockThresholdNotification::class)->first();
    expect($this->alerts->scan()['queued'])->toBe(0);
    $this->article->update(['stock' => 0]);
    expect($this->alerts->scan()['queued'])->toBe(1)->and($low->shouldSend($this->admin, 'mail'))->toBeFalse();
    $out = Notification::sent($this->admin, StockThresholdNotification::class)->last();
    expect($out->level)->toBe('out')->and($out->shouldSend($this->admin, 'mail'))->toBeTrue();
    Notification::assertSentToTimes($this->admin, StockThresholdNotification::class, 2);
});

it('rearms after restocking and skips old queued messages even after another shortage', function (): void {
    $this->alerts->scan();
    $old = Notification::sent($this->admin, StockThresholdNotification::class)->first();
    $this->article->update(['stock' => 20]);
    expect($old->shouldSend($this->admin, 'mail'))->toBeFalse()->and($this->alerts->scan()['queued'])->toBe(0);
    expect(DB::table('stock_alert_deliveries')->count())->toBe(0);
    $this->article->update(['stock' => 2]);
    expect($this->alerts->scan()['queued'])->toBe(1)->and($old->shouldSend($this->admin, 'mail'))->toBeFalse();
});

it('retries abandoned pending work but never requeues successfully delivered notifications', function (): void {
    $this->alerts->scan();
    $notification = Notification::sent($this->admin, StockThresholdNotification::class)->first();
    $this->travel(61)->minutes();
    expect($this->alerts->scan()['queued'])->toBe(1);
    $retry = Notification::sent($this->admin, StockThresholdNotification::class)->last();
    expect($retry->token)->toBe($notification->token);
    $notification->afterSending($this->admin, 'mail', null);
    expect($notification->shouldSend($this->admin, 'mail'))->toBeFalse();
    $this->travel(120)->minutes();
    expect($this->alerts->scan()['queued'])->toBe(0);
});

it('rechecks admin role and active status when the queued notification runs', function (): void {
    $this->alerts->scan();
    $notification = Notification::sent($this->admin, StockThresholdNotification::class)->first();
    $this->admin->forceFill(['active' => false])->save();
    expect($notification->shouldSend($this->admin, 'mail'))->toBeFalse();
    $this->admin->forceFill(['active' => true])->save();
    $this->admin->syncRoles(['superviseur']);
    expect($notification->shouldSend($this->admin, 'mail'))->toBeFalse();
});

it('marks delivery only after the mail channel succeeds and suppresses duplicate queued work', function (): void {
    $this->alerts->scan();
    $notification = Notification::sent($this->admin, StockThresholdNotification::class)->first();
    $channels     = new ChannelManager(app());
    $channels->extend('mail', fn () => new class
    {
        public function send(object $notifiable, StockThresholdNotification $notification): void
        {
            throw new RuntimeException('SMTP unavailable');
        }
    });
    expect(fn () => $channels->sendNow($this->admin, $notification))->toThrow(RuntimeException::class, 'SMTP unavailable');
    expect(DB::table('stock_alert_deliveries')->value('notified_at'))->toBeNull();
    $success = new ChannelManager(app());
    $channel = new class
    {
        public int $calls = 0;

        public function send(object $notifiable, StockThresholdNotification $notification): string
        {
            $this->calls++;

            return 'accepted';
        }
    };
    $success->extend('mail', fn () => $channel);
    $success->sendNow($this->admin, $notification);
    $success->sendNow($this->admin, $notification);
    expect($channel->calls)->toBe(1)->and(DB::table('stock_alert_deliveries')->value('notified_at'))->not->toBeNull();
});

it('can retry a queue dispatch failure without blocking inventory operations', function (): void {
    Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('Queue unavailable'));
    expect($this->alerts->scan())->toBe(['queued' => 0, 'failed' => 1]);
    expect(DB::table('stock_alert_deliveries')->value('queued_at'))->toBeNull();
    Notification::fake();
    expect($this->alerts->scan()['queued'])->toBe(1);
});

it('renders a French stock mail containing the article quantity unit and threshold', function (): void {
    $this->alerts->scan();
    $notification = Notification::sent($this->admin, StockThresholdNotification::class)->first();
    $mail         = $notification->toMail($this->admin);
    expect($mail->subject)->toContain('Seuil', 'BEKERS');
    expect((string) $mail->render())->toContain('BEKERS', '3 canette', '5 canette');
    expect($notification)->toBeInstanceOf(Illuminate\Contracts\Queue\ShouldQueue::class);
    expect($notification->afterCommit)->toBeTrue()->and($notification->queue)->toBe('stock-alerts');
});

it('does not send duplicate notifications from a remote replica', function (): void {
    config(['sync.mode' => 'replica']);
    expect($this->alerts->scan()['queued'])->toBe(0);
    Notification::assertNothingSent();
});

it('exposes the notification scan through the scheduled artisan command', function (): void {
    $this->artisan('stock:notify')->assertSuccessful();
    Notification::assertSentTo($this->admin, StockThresholdNotification::class);
});
