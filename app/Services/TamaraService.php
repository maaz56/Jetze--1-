<?php

namespace App\Services;

use App\Exceptions\TamaraCheckoutException;
use App\Models\CustomerSetting;
use App\Models\HotelPaymentAttempt;
use App\Models\PaymentAttempt;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Tamara API client shared by flight and hotel payments.
 *
 * Flow: create a checkout session, send the customer to checkout_url, then
 * (after the customer approves) authorise the order and capture it. The
 * authoritative order state is always re-read through the API, never taken from
 * redirect parameters or the webhook body.
 */
class TamaraService
{
    public const STATUS_NEW = 'new';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_AUTHORISED = 'authorised';

    public const STATUS_PARTIALLY_CAPTURED = 'partially_captured';

    public const STATUS_FULLY_CAPTURED = 'fully_captured';

    public const STATUS_CANCELED = 'canceled';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_EXPIRED = 'expired';

    /** Tamara requires a shipping company on capture; these are digital products. */
    public const SHIPPING_COMPANY_FLIGHT = 'Jetze e-ticket';

    public const SHIPPING_COMPANY_HOTEL = 'Jetze hotel voucher';

    /** Webhook events Tamara can send for an order. */
    public const WEBHOOK_EVENTS = [
        'order_approved',
        'order_authorised',
        'order_canceled',
        'order_captured',
        'order_refunded',
        'order_declined',
        'order_expired',
    ];

    /** Only two-decimal settlement currencies are supported. */
    private const SETTLEMENT_CURRENCIES = ['AED', 'SAR'];

    private const COUNTRY_BY_CALLING_CODE = [
        '971' => 'AE',
        '966' => 'SA',
        '973' => 'BH',
        '965' => 'KW',
        '968' => 'OM',
    ];

    public function __construct(private readonly CurrencyConversionService $currencyConversion) {}

    /**
     * Calculate the immutable Tamara customer charge. Fees are applied in the
     * booking currency (same as Nomod and Tabby) and the total is then
     * converted to the Tamara settlement currency.
     *
     * @return array<string, string>
     */
    public function checkoutMoney(mixed $baseAmount, string $currency): array
    {
        $currency = strtoupper($currency);
        $baseAmount = $this->decimalAmount($baseAmount);
        $settings = CustomerSetting::query()->first();
        $percentageRate = $this->decimalString($settings?->tamara_percentage_charge ?? '0');
        $fixedFee = $this->decimalString($settings?->tamara_fixed_charge ?? '0');
        $percentageFee = bcdiv(bcmul($baseAmount, $percentageRate, 8), '100', 8);
        $feeAmount = bcadd($percentageFee, $fixedFee, 8);
        $amount = $this->decimalAmount(bcadd($baseAmount, $feeAmount, 8));

        $providerCurrency = $this->providerCurrency();
        $providerMoney = $this->currencyConversion->convertMoney($amount, $currency, $providerCurrency);
        $exchangeRate = bcdiv(
            $this->currencyConversion->rateToBase($currency),
            $this->currencyConversion->rateToBase($providerCurrency),
            12,
        );

        return [
            'amount' => $amount,
            'currency' => $currency,
            'base_amount' => $baseAmount,
            'percentage_fee' => $percentageFee,
            'fixed_fee' => $fixedFee,
            'fee_amount' => $feeAmount,
            'percentage_rate' => $percentageRate,
            'provider_amount' => $this->decimalAmount($providerMoney['amount']),
            'provider_currency' => $providerCurrency,
            'exchange_rate' => $exchangeRate,
        ];
    }

    /**
     * Create a Tamara checkout session. POST is not retried: a timed-out
     * request may still have created a session.
     *
     * @param  array{first_name: string, last_name: string, phone_number: string, email?: ?string}  $consumer
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $shippingAddress  Omitted from the request when empty (digital orders).
     * @param  array<string, mixed>  $riskAssessment
     * @return array{order_id: string, checkout_id: string, checkout_url: string}
     */
    public function createCheckout(
        PaymentAttempt|HotelPaymentAttempt $attempt,
        array $consumer,
        array $items,
        string $description,
        ?string $returnOrigin,
        array $shippingAddress,
        array $riskAssessment,
        string $locale,
    ): array {
        $amount = $this->decimalAmount($attempt->provider_amount);
        $currency = strtoupper((string) $attempt->provider_currency);

        if ((float) $amount < 0.1 || $currency !== $this->providerCurrency()) {
            throw new TamaraCheckoutException('The locked Tamara payment amount or currency is invalid.');
        }

        $phone = $this->normalizePhone($consumer['phone_number'] ?? null);
        if ($phone === null) {
            throw new TamaraCheckoutException('The customer phone number is not supported by Tamara.');
        }

        $payload = [
            'order_reference_id' => $attempt->reference_id,
            'total_amount' => $this->money($amount, $currency),
            'shipping_amount' => $this->money('0', $currency),
            'tax_amount' => $this->money('0', $currency),
            'description' => mb_substr($description, 0, 256),
            'country_code' => $this->countryCodeForPhone($phone),
            'locale' => $locale,
            'platform' => 'Jetze',
            'is_mobile' => false,
            'consumer' => array_filter([
                'first_name' => $consumer['first_name'],
                'last_name' => $consumer['last_name'],
                'phone_number' => $phone,
                'email' => $consumer['email'] ?? null,
            ], static fn ($value): bool => $value !== null && $value !== ''),
            'items' => $items,
            'risk_assessment' => $riskAssessment,
            'merchant_url' => [
                'success' => $this->redirectUrl('success', $attempt, $returnOrigin),
                'failure' => $this->redirectUrl('failure', $attempt, $returnOrigin),
                'cancel' => $this->redirectUrl('cancelled', $attempt, $returnOrigin),
            ],
        ];

        if ($shippingAddress !== []) {
            $payload['shipping_address'] = $shippingAddress;
        }

        $response = $this->client()->post('checkout', $payload);

        if (! $response->successful()) {
            $this->logFailure('Tamara checkout API rejected the request.', $response, [
                'payment_attempt_uuid' => $attempt->uuid,
                'reference_id' => $attempt->reference_id,
                'amount' => $amount,
                'currency' => $currency,
            ]);

            // The HTTP status travels as the exception code so callers can tell
            // a rejected order (4xx) from an outage (5xx).
            throw new TamaraCheckoutException(sprintf(
                'Tamara checkout creation failed with HTTP status %d.',
                $response->status(),
            ), $response->status());
        }

        $orderId = data_get($response->json(), 'order_id');
        $checkoutId = data_get($response->json(), 'checkout_id');
        $checkoutUrl = data_get($response->json(), 'checkout_url');

        if (! is_string($orderId) || $orderId === ''
            || ! is_string($checkoutId) || $checkoutId === ''
            || ! is_string($checkoutUrl) || ! filter_var($checkoutUrl, FILTER_VALIDATE_URL)) {
            throw new TamaraCheckoutException('Tamara returned an invalid checkout response.');
        }

        return [
            'order_id' => $orderId,
            'checkout_id' => $checkoutId,
            'checkout_url' => $checkoutUrl,
        ];
    }

    /**
     * Fetch the authoritative order state from Tamara.
     *
     * @return array<string, mixed>
     */
    public function getOrder(string $orderId): array
    {
        $response = $this->client()->get('orders/'.rawurlencode($orderId));

        return $this->jsonOrFail($response, 'order retrieval', ['order_id' => $orderId]);
    }

    /** @return array<string, mixed> */
    public function authoriseOrder(string $orderId): array
    {
        $response = $this->client()->post('orders/'.rawurlencode($orderId).'/authorise');

        return $this->jsonOrFail($response, 'order authorisation', ['order_id' => $orderId]);
    }

    /**
     * Capture the order. Tamara needs shipping details even for digital goods;
     * the idempotency key makes a retry safe.
     *
     * @return array<string, mixed>
     */
    public function captureOrder(
        string $orderId,
        mixed $amount,
        string $currency,
        string $shippingCompany,
        string $idempotencyKey,
    ): array {
        $response = $this->client()
            ->withHeaders(['X-Idempotency-Key' => $idempotencyKey])
            ->post('payments/capture', [
                'order_id' => $orderId,
                'total_amount' => $this->money($amount, $currency),
                'shipping_info' => [
                    'shipped_at' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'),
                    'shipping_company' => $shippingCompany,
                ],
            ]);

        return $this->jsonOrFail($response, 'order capture', [
            'order_id' => $orderId,
            'idempotency_key' => $idempotencyKey,
        ]);
    }

    /**
     * Cancel an authorised order (releases the customer's instalment plan).
     *
     * @return array<string, mixed>
     */
    public function cancelOrder(string $orderId, mixed $amount, string $currency, string $idempotencyKey): array
    {
        $response = $this->client()
            ->withHeaders(['X-Idempotency-Key' => $idempotencyKey])
            ->post('orders/'.rawurlencode($orderId).'/cancel', [
                'total_amount' => $this->money($amount, $currency),
            ]);

        return $this->jsonOrFail($response, 'order cancellation', ['order_id' => $orderId]);
    }

    /**
     * Refund (part of) a captured order.
     *
     * @return array<string, mixed>
     */
    public function refundOrder(string $orderId, mixed $amount, string $currency, string $comment, string $idempotencyKey): array
    {
        $response = $this->client()
            ->withHeaders(['X-Idempotency-Key' => $idempotencyKey])
            ->post('payments/simplified-refund/'.rawurlencode($orderId), [
                'total_amount' => $this->money($amount, $currency),
                'comment' => $comment,
            ]);

        return $this->jsonOrFail($response, 'order refund', ['order_id' => $orderId]);
    }

    /**
     * @param  list<string>  $events
     * @return array<string, mixed>
     */
    public function registerWebhook(string $url, array $events): array
    {
        $this->assertHttpsUrl($url);

        $response = $this->client()->post('webhooks', [
            'type' => 'order',
            'url' => $url,
            'events' => array_values($events),
        ]);

        return $this->jsonOrFail($response, 'webhook registration');
    }

    /**
     * @param  list<string>  $events
     * @return array<string, mixed>
     */
    public function updateWebhook(string $webhookId, string $url, array $events): array
    {
        $this->assertHttpsUrl($url);

        $response = $this->client()->put('webhooks/'.rawurlencode($webhookId), [
            'url' => $url,
            'events' => array_values($events),
        ]);

        return $this->jsonOrFail($response, 'webhook update');
    }

    /** @return array<string, mixed> */
    public function retrieveWebhook(string $webhookId): array
    {
        return $this->jsonOrFail(
            $this->client()->get('webhooks/'.rawurlencode($webhookId)),
            'webhook retrieval',
        );
    }

    public function deleteWebhook(string $webhookId): void
    {
        $response = $this->client()->delete('webhooks/'.rawurlencode($webhookId));

        if (! $response->successful()) {
            $this->logFailure('Tamara webhook deletion failed.', $response);

            throw new TamaraCheckoutException(sprintf(
                'Tamara webhook deletion failed with HTTP status %d.',
                $response->status(),
            ));
        }
    }

    /**
     * Verify the HS256 JWT Tamara sends with every webhook (signed with the
     * notification token) and return its claims.
     *
     * @return array<string, mixed>
     */
    public function verifyNotificationToken(string $jwt): array
    {
        $secret = (string) config('services.tamara.notification_token');
        if ($secret === '') {
            throw new TamaraCheckoutException('Tamara notification token is not configured.');
        }

        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new TamaraCheckoutException('Malformed Tamara notification token.');
        }

        [$encodedHeader, $encodedClaims, $encodedSignature] = $parts;
        $header = $this->decodeJwtPart($encodedHeader);

        // Accept HS256 only: never trust the algorithm named by the token.
        if (($header['alg'] ?? null) !== 'HS256') {
            throw new TamaraCheckoutException('Unsupported Tamara notification token algorithm.');
        }

        $expected = $this->base64UrlEncode(hash_hmac('sha256', $encodedHeader.'.'.$encodedClaims, $secret, true));
        if (! hash_equals($expected, $encodedSignature)) {
            throw new TamaraCheckoutException('Invalid Tamara notification token signature.');
        }

        $claims = $this->decodeJwtPart($encodedClaims);
        if (isset($claims['exp']) && (! is_numeric($claims['exp']) || (int) $claims['exp'] < time())) {
            throw new TamaraCheckoutException('Tamara notification token has expired.');
        }

        return $claims;
    }

    /** Whether Tamara may be offered for this customer mobile number. */
    public function isEligiblePhone(?string $phone): bool
    {
        return $this->normalizePhone($phone) !== null;
    }

    /**
     * Normalise to +<code><number> when the number has an allowed country code
     * and a 8-9 digit subscriber number (the range Tamara accepts).
     */
    public function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        $digits = str_starts_with($digits, '00') ? substr($digits, 2) : $digits;

        foreach ((array) config('services.tamara.allowed_phone_codes', []) as $code) {
            if ($code === '' || ! str_starts_with($digits, $code)) {
                continue;
            }

            $subscriberLength = strlen($digits) - strlen($code);
            if ($subscriberLength >= 8 && $subscriberLength <= 9) {
                return '+'.$digits;
            }
        }

        return null;
    }

    /** Tamara country code (AE, SA, BH, KW, OM) for a normalised phone number. */
    public function countryCodeForPhone(string $phone): string
    {
        $digits = ltrim(preg_replace('/\D+/', '', $phone), '0');

        foreach (self::COUNTRY_BY_CALLING_CODE as $code => $country) {
            if (str_starts_with($digits, (string) $code)) {
                return $country;
            }
        }

        throw new TamaraCheckoutException('The customer phone number is not supported by Tamara.');
    }

    public function providerCurrency(): string
    {
        $currency = strtoupper((string) config('services.tamara.currency', 'AED'));

        if (! in_array($currency, self::SETTLEMENT_CURRENCIES, true)) {
            throw new TamaraCheckoutException('The Tamara settlement currency must be AED or SAR.');
        }

        return $currency;
    }

    public function isSandbox(): bool
    {
        return str_contains((string) config('services.tamara.base_url'), 'api-sandbox');
    }

    private function client(): PendingRequest
    {
        $baseUrl = (string) config('services.tamara.base_url');
        $token = (string) config('services.tamara.api_token');

        if ($token === '' || ! $this->isHttpsUrl($baseUrl)) {
            throw new TamaraCheckoutException('Tamara is not configured.');
        }

        return Http::baseUrl($baseUrl)
            ->acceptJson()
            ->asJson()
            ->withToken($token)
            ->connectTimeout(5)
            ->timeout((int) config('services.tamara.timeout', 15));
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function jsonOrFail(Response $response, string $action, array $context = []): array
    {
        if (! $response->successful() || ! is_array($response->json())) {
            $this->logFailure("Tamara {$action} failed.", $response, $context);

            throw new TamaraCheckoutException(sprintf(
                'Tamara %s failed with HTTP status %d.',
                $action,
                $response->status(),
            ));
        }

        return $response->json();
    }

    /** @return array{amount: float, currency: string} */
    private function money(mixed $amount, string $currency): array
    {
        return [
            'amount' => (float) $this->decimalAmount($amount),
            'currency' => strtoupper($currency),
        ];
    }

    private function redirectUrl(
        string $type,
        PaymentAttempt|HotelPaymentAttempt $attempt,
        ?string $returnOrigin,
    ): string {
        $url = $returnOrigin
            ? rtrim($returnOrigin, '/')."/payment/tamara/{$type}"
            : config("services.tamara.redirects.{$type}");

        if (! is_string($url) || ! $this->isHttpsUrl($url)) {
            throw new TamaraCheckoutException("Tamara {$type} redirect URL is not configured with a valid HTTPS URL.");
        }

        $separator = str_contains($url, '?') ? '&' : '?';
        $query = ['payment_attempt' => $attempt->uuid];

        if ($attempt instanceof HotelPaymentAttempt) {
            $query['payment_type'] = 'hotel';
        }

        // An opaque local identifier for the return-page UI only; it is never
        // accepted as proof that a payment succeeded.
        return $url.$separator.http_build_query($query);
    }

    /** @return array<string, mixed> */
    private function decodeJwtPart(string $part): array
    {
        $decoded = base64_decode(strtr($part, '-_', '+/'), true);
        $data = $decoded === false ? null : json_decode($decoded, true);

        if (! is_array($data)) {
            throw new TamaraCheckoutException('Malformed Tamara notification token.');
        }

        return $data;
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function assertHttpsUrl(string $url): void
    {
        if (! $this->isHttpsUrl($url)) {
            throw new TamaraCheckoutException('The Tamara webhook URL must be HTTPS.');
        }
    }

    /** @param array<string, mixed> $context */
    private function logFailure(string $message, Response $response, array $context = []): void
    {
        Log::warning($message, $context + [
            'http_status' => $response->status(),
            'response_body' => mb_substr($response->body(), 0, 4000),
        ]);
    }

    private function decimalAmount(mixed $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }

    private function decimalString(mixed $amount): string
    {
        $value = (string) $amount;

        return preg_match("/^-?\d+(?:\.\d+)?$/", $value) ? $value : '0';
    }

    private function isHttpsUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL)
            && strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https';
    }
}
