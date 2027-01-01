<?php

use App\Models\PaymentAttempt;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\TamaraFixtures;

beforeEach(function () {
    config()->set('services.tamara.api_token', 'test-api-token');
    config()->set('services.tamara.base_url', 'https://api-sandbox.tamara.co');
    config()->set('services.tamara.currency', 'AED');
    Queue::fake();

    $this->user = TamaraFixtures::user();
});

function tamaraAgedAttempt($test, array $overrides = [], int $createdMinutesAgo = 30, int $updatedMinutesAgo = 10): PaymentAttempt
{
    $attempt = TamaraFixtures::attempt(TamaraFixtures::booking($test->user), $overrides);
    DB::table('payment_attempts')->where('id', $attempt->id)->update([
        'created_at' => now()->subMinutes($createdMinutesAgo),
        'updated_at' => now()->subMinutes($updatedMinutesAgo),
    ]);

    return $attempt->fresh();
}

it('settles a stale created attempt whose webhook and return were both missed', function () {
    $attempt = tamaraAgedAttempt($this, ['provider_charge_id' => 'order-stale']);
    Http::fake([
        '*/orders/order-stale' => Http::response(TamaraFixtures::order($attempt, 'declined')),
    ]);

    $this->artisan('payments:tamara:sync-pending')
        ->expectsOutputToContain('Synced 1 pending Tamara payment(s); 0 failed.')
        ->assertExitCode(0);

    expect($attempt->fresh()->status)->toBe(PaymentAttempt::STATUS_FAILED);
});

it('skips attempts that are settled, too fresh, too old, or belong to another provider', function () {
    tamaraAgedAttempt($this, ['status' => PaymentAttempt::STATUS_PAID, 'provider_charge_id' => 'order-paid']);
    tamaraAgedAttempt($this, ['provider_charge_id' => 'order-fresh'], 1, 1);
    tamaraAgedAttempt($this, ['provider_charge_id' => 'order-old'], 60 * 24 * 4, 60 * 24 * 4);
    tamaraAgedAttempt($this, ['provider' => PaymentAttempt::PROVIDER_TABBY, 'provider_charge_id' => 'pay-1']);
    tamaraAgedAttempt($this, ['provider_charge_id' => null]);
    Http::fake();

    $this->artisan('payments:tamara:sync-pending')
        ->expectsOutputToContain('Synced 0 pending Tamara payment(s); 0 failed.')
        ->assertExitCode(0);

    Http::assertNothingSent();
});

it('keeps going and reports failures when Tamara errors for one attempt', function () {
    $broken = tamaraAgedAttempt($this, ['provider_charge_id' => 'order-broken']);
    $good = tamaraAgedAttempt($this, ['provider_charge_id' => 'order-good']);
    Http::fake([
        '*/orders/order-broken' => Http::response([], 500),
        '*/orders/order-good' => Http::response(TamaraFixtures::order($good, 'expired')),
    ]);

    $this->artisan('payments:tamara:sync-pending')
        ->expectsOutputToContain('Synced 1 pending Tamara payment(s); 1 failed.')
        ->assertExitCode(0);

    expect($broken->fresh()->status)->toBe(PaymentAttempt::STATUS_CREATED)
        ->and($good->fresh()->status)->toBe(PaymentAttempt::STATUS_FAILED);
});

it('is scheduled every five minutes without overlap', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'payments:tamara:sync-pending'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/5 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});
