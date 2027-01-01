<?php

use App\Services\TamaraService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('services.tamara.api_token', 'test-api-token');
    config()->set('services.tamara.base_url', 'https://api-sandbox.tamara.co');
    config()->set('services.tamara.webhook_url', 'https://jetze.test/api/webhooks/tamara');
});

it('registers the webhook for every order event and prints the webhook id', function () {
    Http::fake(['*/webhooks' => Http::response(['webhook_id' => 'hook-1', 'url' => 'https://jetze.test/api/webhooks/tamara'])]);

    $this->artisan('payments:tamara:register-webhook')
        ->expectsOutputToContain('hook-1')
        ->assertExitCode(0);

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->data() === [
            'type' => 'order',
            'url' => 'https://jetze.test/api/webhooks/tamara',
            'events' => TamaraService::WEBHOOK_EVENTS,
        ]);
});

it('registers an explicit url argument', function () {
    Http::fake(['*/webhooks' => Http::response(['webhook_id' => 'hook-2'])]);

    $this->artisan('payments:tamara:register-webhook', ['url' => 'https://other.test/hook'])->assertExitCode(0);

    Http::assertSent(fn (Request $request) => $request->data()['url'] === 'https://other.test/hook');
});

it('refuses a non-https url without calling Tamara', function () {
    Http::fake();
    config()->set('services.tamara.webhook_url', 'http://jetze.test/hook');

    $this->artisan('payments:tamara:register-webhook')->assertExitCode(1);

    Http::assertNothingSent();
});

it('updates, shows and deletes an existing webhook by id', function () {
    Http::fake(['*/webhooks/hook-1' => Http::response(['webhook_id' => 'hook-1', 'url' => 'https://jetze.test/api/webhooks/tamara', 'events' => ['order_approved']])]);

    $this->artisan('payments:tamara:register-webhook', ['--update' => 'hook-1'])->assertExitCode(0);
    $this->artisan('payments:tamara:register-webhook', ['--show' => 'hook-1'])->expectsOutputToContain('hook-1')->assertExitCode(0);
    $this->artisan('payments:tamara:register-webhook', ['--delete' => 'hook-1'])->assertExitCode(0);

    Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
        && $request->data()['events'] === TamaraService::WEBHOOK_EVENTS);
    Http::assertSent(fn (Request $request) => $request->method() === 'GET');
    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE');
});

it('reports a Tamara failure instead of crashing', function () {
    Http::fake(['*/webhooks' => Http::response(['message' => 'nope'], 400)]);

    $this->artisan('payments:tamara:register-webhook')->assertExitCode(1);
});
