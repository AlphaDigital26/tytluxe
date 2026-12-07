<?php

namespace App\Services\TripJack;

use App\Services\TripJack\Exceptions\TripJackApiException;
use App\Services\TripJack\Exceptions\TripJackAuthException;
use App\Services\TripJack\Exceptions\TripJackTimeoutException;
use App\Support\UatRecorder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * TripJack TripSafe (travel insurance) API v2.0 client: search plans, book,
 * booking detail, and amendments (raise → confirm) for cancellations and
 * corrections. Same retry/log/exception pattern as TripJackCabClient.
 *
 * Replies are {success, message, data} or {success: false, error: {code,
 * message}} — except the amendment calls, which return their object directly
 * on success, and an auth failure (401), which is a raw {status, error,
 * message} object.
 *
 * Booking and amendment calls are sent once only (no retry): a timeout
 * doesn't mean TripJack didn't act on them.
 */
class TripJackInsuranceClient
{
    protected string $apiKey;

    protected string $baseUrl;

    protected int $timeout;

    protected int $connectTimeout;

    protected int $retryTimes;

    public function __construct()
    {
        $this->apiKey = (string) \App\Support\TripJackMode::apiKey('insurance');
        $this->baseUrl = rtrim((string) \App\Support\TripJackMode::value('insurance', 'insurance.base_url'), '/');
        $this->timeout = (int) config('services.tripjack.timeout');
        $this->connectTimeout = (int) config('services.tripjack.connect_timeout');
        $this->retryTimes = (int) config('services.tripjack.retry_times');
    }

    /** TripJack allows 40 requests a minute; searches stop at this, leaving room for bookings. */
    public const SEARCHES_PER_MINUTE = 30;

    /** Plans for a trip: {searchId, productInfo: [...]}. */
    public function search(array $payload): array
    {
        // Site-wide (all visitors together), not per visitor. Over the limit
        // the guest sees "please try again in a moment"; bookings and
        // amendments are never held back.
        if (! RateLimiter::attempt('tripjack-insurance-search', self::SEARCHES_PER_MINUTE, fn () => true, 60)) {
            throw new TripJackApiException('TripJack insurance search limit reached for this minute.', status: 429, errorCode: 'RATE_LIMITED');
        }

        return $this->request('POST', '/search', $payload)['data'] ?? [];
    }

    /** Creates the booking (paid from our wallet when paymentOptions is sent): {bookingId, status, tnc, paymentResult}. */
    public function book(array $payload): array
    {
        return $this->request('POST', '/booking', $payload, retry: false)['data'] ?? [];
    }

    /** Status, travellers with policy numbers and certificate links. */
    public function bookingDetail(string $bookingId): array
    {
        return $this->request('GET', '/booking/'.rawurlencode($bookingId))['data'] ?? [];
    }

    /** Asks what a cancellation/correction would refund or cost. Changes nothing. */
    public function raiseAmendment(array $payload): array
    {
        return $this->request('POST', '/amendment/raise', ['amendmentId' => ''] + $payload, retry: false);
    }

    /** Carries out a raised amendment. */
    public function confirmAmendment(array $payload): array
    {
        return $this->request('POST', '/amendment/confirm', $payload, retry: false);
    }

    protected function request(string $method, string $path, array $payload = [], bool $retry = true): array
    {
        $url = $this->baseUrl.$path;
        $startedAt = microtime(true);

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'apikey' => $this->apiKey,
            ])
                ->timeout($this->timeout)
                ->connectTimeout($this->connectTimeout)
                ->retry($retry ? $this->retryTimes : 1, fn (int $attempt) => 1000 * (2 ** ($attempt - 1)), function ($exception) {
                    return $exception instanceof ConnectionException
                        || ($exception instanceof \Illuminate\Http\Client\RequestException
                            && ($exception->response->status() >= 500 || $exception->response->status() === 429));
                }, throw: false)
                ->send($method, $url, $method === 'GET' ? [] : ['json' => $payload]);
        } catch (ConnectionException $e) {
            $this->log($method, $url, null, $startedAt, $payload, ['exception' => $e->getMessage()], true);
            throw new TripJackTimeoutException("TripJack insurance request timed out: {$url}", previous: $e);
        }

        $body = $response->json() ?? [];
        $failed = $response->failed() || (array_key_exists('success', $body) && $body['success'] === false)
            || ! empty($body['errorMessage']);
        $this->log($method, $url, $response->status(), $startedAt, $payload, $body, $failed);
        UatRecorder::record('insurance', $path, $payload, $response->body());

        // A 403 carrying a business message ("You are not authorized to amend this booking")
        // is a refusal for that booking, not a bad API key.
        $refusal = $response->status() === 403 && filled($body['error']['message'] ?? null)
            && ($body['error']['code'] ?? null) !== 'UNAUTHORIZED_APIKEY';
        if (! $refusal && ($response->status() === 401 || $response->status() === 403 || ($body['error']['code'] ?? null) === 'UNAUTHORIZED_APIKEY')) {
            throw new TripJackAuthException("TripJack insurance auth failed ({$response->status()}) on {$url}: ".$response->body());
        }

        if ($failed) {
            $message = $body['error']['message'] ?? $body['errorMessage'] ?? $body['message'] ?? $response->body();
            $code = $body['error']['code'] ?? null;

            throw new TripJackApiException(
                "TripJack insurance API error on {$url}: {$message}",
                status: $response->status(),
                errorCode: $code !== null ? (string) $code : null,
                body: $body,
            );
        }

        return $body;
    }

    protected function log(string $method, string $url, ?int $status, float $startedAt, array $request, array $response, bool $full): void
    {
        Log::channel('tripjack')->info('tripjack_insurance_request', [
            'method' => $method,
            'url' => $url,
            'status' => $status,
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'request' => TripJackFlightClient::maskPii($request),
            'response' => $full ? TripJackFlightClient::maskPii($response) : ['success' => $response['success'] ?? null, 'message' => $response['message'] ?? null],
        ]);
    }
}
