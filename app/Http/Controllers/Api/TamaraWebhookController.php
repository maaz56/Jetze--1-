<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TamaraCheckoutException;
use App\Http\Controllers\Controller;
use App\Models\PaymentAttempt;
use App\Models\PaymentWebhookEvent;
use App\Services\TamaraPaymentReconciler;
use App\Services\TamaraService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use JsonException;
use Throwable;

/**
 * Tamara signs every webhook with a JWT (HS256, keyed with the notification
 * token), sent as the `tamaraToken` query parameter and as a bearer token. The
 * payload is only used to find the attempt: the reconciler always re-reads the
 * authoritative order from the Tamara API.
 *
 * Non-200 responses make Tamara retry (1, 3, 10, 25, 60 minutes), so unknown
 * attempts and reconciliation failures deliberately return errors.
 */
class TamaraWebhookController extends Controller
{
    public function __construct(
        private readonly TamaraService $tamaraService,
        private readonly TamaraPaymentReconciler $reconciler,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        if (! $this->hasValidToken($request)) {
            Log::warning('Rejected Tamara webhook with a missing or invalid token.', [
                'ip' => $request->ip(),
            ]);

            return response()->json(['message' => 'Invalid webhook credentials.'], 401);
        }

        $rawBody = $request->getContent();
        if (strlen($rawBody) > 1024 * 1024) {
            return response()->json(['message' => 'Webhook payload is too large.'], 413);
        }

        try {
            $payload = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return response()->json(['message' => 'Invalid webhook JSON.'], 400);
        }

        $orderId = is_array($payload) ? ($payload['order_id'] ?? null) : null;
        $eventType = is_array($payload) ? strtolower((string) ($payload['event_type'] ?? '')) : '';
        if (! is_string($orderId) || $orderId === '' || strlen($orderId) > 128 || $eventType === '') {
            return response()->json(['message' => 'Invalid webhook event.'], 400);
        }

        // Tamara sends no event ID; the transaction IDs tell apart events that
        // share an order and a type (for example two partial refunds).
        $eventId = 'tamara:'.hash('sha256', implode('|', [
            $orderId,
            $eventType,
            data_get($payload, 'data.capture_id', ''),
            data_get($payload, 'data.refund_id', ''),
            data_get($payload, 'data.cancel_id', ''),
        ]));

        Log::info('Tamara webhook received.', ['order_id' => $orderId, 'event_type' => $eventType]);

        $reference = strtoupper((string) ($payload['order_reference_id'] ?? ''));
        if (str_starts_with($reference, 'JETZE-HOTEL-')) {
            // Hotel payments are not enabled for Tamara yet.
            return response()->json(['received' => true, 'ignored' => true]);
        }

        return $this->handleFlight($eventId, $eventType, $orderId, $payload);
    }

    private function handleFlight(string $eventId, string $eventType, string $orderId, array $payload): JsonResponse
    {
        [$event, $isNew] = $this->recordEvent($eventId, $eventType, $payload);
        if (! $isNew && in_array($event->processing_status, ['processed', 'ignored'], true)) {
            return response()->json(['received' => true]);
        }

        $attempt = PaymentAttempt::query()
            ->where('provider', PaymentAttempt::PROVIDER_TAMARA)
            ->where('provider_charge_id', $orderId)
            ->first();

        if (! $attempt) {
            // The attempt may not be committed yet; a 404 makes Tamara retry.
            $event->update(['processing_status' => 'retry']);

            return response()->json(['message' => 'Payment attempt not found.'], 404);
        }

        try {
            $this->reconciler->syncFlight($attempt);
        } catch (Throwable $exception) {
            $event->update(['processing_status' => 'retry']);

            Log::error('Tamara webhook could not be reconciled.', [
                'event_id' => $event->event_id,
                'payment_attempt_uuid' => $attempt->uuid,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return response()->json(['message' => 'Webhook reconciliation failed.'], 500);
        }

        $event->update([
            'payment_attempt_id' => $attempt->id,
            'processing_status' => 'processed',
            'processed_at' => now(),
        ]);

        return response()->json(['received' => true]);
    }

    private function hasValidToken(Request $request): bool
    {
        $candidates = array_filter([
            (string) $request->bearerToken(),
            (string) $request->query('tamaraToken', ''),
        ]);

        foreach ($candidates as $token) {
            try {
                $this->tamaraService->verifyNotificationToken($token);

                return true;
            } catch (TamaraCheckoutException) {
                // Try the next candidate.
            }
        }

        return false;
    }

    /** @return array{PaymentWebhookEvent, bool} */
    private function recordEvent(string $eventId, string $eventType, array $payload): array
    {
        try {
            return [PaymentWebhookEvent::create([
                'provider' => PaymentAttempt::PROVIDER_TAMARA,
                'event_id' => $eventId,
                'event_type' => $eventType,
                'signature_verified' => true,
                'processing_status' => 'received',
                'payload' => $payload,
                'received_at' => now(),
            ]), true];
        } catch (QueryException $exception) {
            $event = PaymentWebhookEvent::query()
                ->where('provider', PaymentAttempt::PROVIDER_TAMARA)
                ->where('event_id', $eventId)
                ->first();

            if (! $event) {
                throw $exception;
            }

            return [$event, false];
        }
    }
}
