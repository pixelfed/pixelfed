<?php

namespace App\Services;

use App\Exceptions\InvalidDeliveryDestinationException;
use App\Models\Group;
use App\Models\Profile;
use App\Services\Federation\FederationPolicy;
use App\Util\ActivityPub\Helpers;
use App\Util\ActivityPub\HttpSignature;
use App\Util\ActivityPub\Signatures\DeliverySigner;
use App\Util\ActivityPub\Signatures\SignatureFormat;
use App\Util\ActivityPub\Signatures\SignatureNegotiator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool as HttpPool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use JsonException;
use RuntimeException;
use Throwable;

class ActivityPubDeliveryService
{
    private const string CONTENT_TYPE = 'application/ld+json; profile="https://www.w3.org/ns/activitystreams"';

    /**
     * Rejection reasons that say something about the remote host rather than
     * about one inbox row. Only these count against the domain's health.
     */
    private const array HOST_LEVEL_REASONS = [
        Helpers::URL_UNRESOLVED,
        Helpers::URL_PRIVATE_IP,
    ];

    public Profile|Group|null $sender = null;

    public ?string $to = null;

    public mixed $payload = null;

    public static function queue(): static
    {
        return new static;
    }

    public function from(Profile|Group $profile): static
    {
        $this->sender = $profile;

        return $this;
    }

    public function to(string $url): static
    {
        $this->to = $url;

        return $this;
    }

    public function payload(mixed $payload): static
    {
        $this->payload = $payload;

        return $this;
    }

    public function send(): void
    {
        $this->queueDelivery(false);
    }

    /**
     * Same as send(), but hands back the remote's response so the caller
     * can decide whether to try again. Null means nothing reached the
     * remote: delivery is skipped outside production, the host is marked
     * unavailable, or the connection failed.
     *
     * @throws InvalidDeliveryDestinationException when the inbox URL fails validation or the host has failed
     */
    public function deliver(): ?Response
    {
        return $this->queueDelivery(true);
    }

    /**
     * Deliver a single ActivityPub activity.
     *
     * @throws InvalidDeliveryDestinationException when the inbox URL fails validation
     */
    protected function queueDelivery(bool $throwWhenHostFailed = false): ?Response
    {
        if (! $this->sender) {
            throw new InvalidArgumentException('Missing ActivityPub sender.');
        }

        if (! $this->to) {
            throw new InvalidArgumentException('Missing ActivityPub destination.');
        }

        if ($this->payload === null) {
            throw new InvalidArgumentException('Missing ActivityPub payload.');
        }

        self::validateSender($this->sender);

        $domain = DeliveryHostService::domain($this->to);

        $destination = self::validateDestination($this->to, self::isDelete($this->payload));

        $url = $destination['url'];

        if (! $url) {
            if ($domain && self::reasonIndictsHost($destination['reason'])) {
                DeliveryHostService::recordFailure($domain);
            }

            throw new InvalidDeliveryDestinationException(
                'Invalid ActivityPub destination URL: '.$destination['reason'],
                $destination['reason']
            );
        }

        if (! app()->environment('production')) {
            Log::info('Skipped ActivityPub delivery outside production', [
                'profile_id' => $this->sender->id,
                'url' => $url,
            ]);

            return null;
        }

        if ($domain && ! DeliveryHostService::allows($domain)) {
            if ($throwWhenHostFailed && DeliveryHostService::isFailed($domain)) {
                throw new InvalidDeliveryDestinationException(
                    'ActivityPub destination host has failed: '.$domain,
                    DeliveryHostService::REASON_FAILED
                );
            }

            Log::info('Skipped ActivityPub delivery to unavailable host', [
                'profile_id' => $this->sender->id,
                'url' => $url,
            ]);

            return null;
        }

        try {
            $payload = self::serializePayload($this->payload);

            $format = SignatureNegotiator::preferred($url);

            $headers = self::signedHeaders(
                $this->sender,
                $url,
                $payload,
                [],
                $format
            );

            $response = self::sendRequest(
                $url,
                $payload,
                $headers
            );

            $fallback = SignatureNegotiator::fallback($format, $response->status());

            if ($fallback !== null) {
                $response = self::retryWithFormat(
                    $this->sender,
                    $url,
                    $payload,
                    [],
                    $fallback
                ) ?? $response;
            }

            if ($response->successful()) {
                DeliveryMetricsService::record(1);
            } else {
                DeliveryMetricsService::record(0, [DeliveryMetricsService::statusReason($response->status()) => 1]);
            }

            if ($domain) {
                if ($response->serverError()) {
                    DeliveryHostService::recordFailure($domain);
                    DeliveryHostService::noteErrors([$domain => DeliveryMetricsService::describe($response->status())]);
                } elseif ($response->successful()) {
                    /*
                     * Only a real 2xx counts as delivered. A 3xx or 4xx
                     * answered but did not take the activity, so the host's
                     * failure count is left untouched (not cleared).
                     */
                    DeliveryHostService::recordSuccess($domain);
                }
            }

            if ($response->redirect()) {
                /*
                 * Requests are sent withoutRedirecting() because the
                 * signature covers (request-target) and Host, so a redirect
                 * means the signed body never reached the inbox.
                 */
                Log::warning('ActivityPub delivery not followed to redirect', [
                    'profile_id' => $this->sender->id,
                    'url' => $url,
                    'status' => $response->status(),
                    'location' => $response->header('Location'),
                ]);
            } elseif ($response->failed()) {
                self::logFailedResponse(
                    $url,
                    $this->sender,
                    $response
                );
            }

            return $response;
        } catch (Throwable $e) {
            if ($e instanceof ConnectionException) {
                DeliveryMetricsService::record(0, [DeliveryMetricsService::classify($e) => 1]);
            }

            if ($domain && $e instanceof ConnectionException) {
                DeliveryHostService::recordFailure($domain);
                DeliveryHostService::noteErrors([$domain => DeliveryMetricsService::describe($e)]);
            }

            Log::warning('ActivityPub delivery failed', [
                'profile_id' => $this->sender->id,
                'url' => $url,
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);

            // Transport failures (remote momentarily unreachable: connection
            // refused / timeout / DNS) are best-effort — this single-delivery
            // path runs synchronously from follow/unfollow, which already
            // committed local state. Log + record host health, but don't
            // propagate to the caller (matches the old non-throwing curl path).
            // Other exception types (invalid sender/destination, signing,
            // serialization) still throw, as they did before the rewrite.
            if ($e instanceof ConnectionException) {
                return null;
            }

            throw $e;
        }
    }

    /**
     * Deliver an activity to multiple inboxes concurrently.
     *
     * The activity is JSON encoded exactly once. That exact serialized string
     * is both signed and transmitted, ensuring the Digest header matches the
     * bytes received by the remote ActivityPub server.
     *
     * Hosts currently marked unavailable by DeliveryHostService are skipped
     * silently (counted in the result, no $onError call). Connection
     * failures and 5xx responses count against the host, as do inbox URLs
     * rejected for a host-level reason (see HOST_LEVEL_REASONS). Any other
     * response clears its failure count.
     *
     * @param  Profile  $profile  Local sender used for HTTP signatures
     * @param  array<int, string>  $audience  Inbox URLs
     * @param  array<string, mixed>  $activity  ActivityPub activity
     * @param  \Closure|null  $onError  fn(Throwable|Response $reason, int $index): void
     * @param  bool  $synchronizeFollowers  Attach a signed FEP-8fcf Collection-Synchronization header to every request
     * @return array{total: int, skipped: int, duplicate: int, invalid: int, sent: int, delivered: int, rejected: int, failed: int}
     *
     * @throws JsonException
     */
    public static function pool(
        Profile|Group $profile,
        array $audience,
        array $activity,
        ?\Closure $onError = null,
        bool $synchronizeFollowers = false
    ): array {
        $result = [
            'total' => count($audience),
            'skipped' => 0,     // host currently marked unavailable
            'duplicate' => 0,   // same inbox URL earlier in this audience
            'invalid' => 0,     // failed validation (dead DNS, banned, malformed)
            'sent' => 0,        // requests actually made
            'delivered' => 0,   // 2xx
            'rejected' => 0,    // 3xx / 4xx / 5xx
            'failed' => 0,      // connection failure or signing error
        ];

        if (empty($audience)) {
            return $result;
        }

        self::validateSender($profile);

        if (! app()->environment('production')) {
            Log::info('Skipped pooled ActivityPub delivery outside production', [
                'profile_id' => $profile->id,
                'destinations' => count($audience),
            ]);

            return $result;
        }

        /*
         * Serialize exactly once.
         *
         * HttpSignature::_digest() accepts raw strings, so this exact payload
         * will be hashed for the Digest header and sent as the request body.
         */
        $payload = self::serializePayload($activity);

        /*
         * FEP-8fcf: the digest of each partial followers collection is
         * looked up once, the header itself differs per destination since
         * it is scoped to the authority of the receiving inbox.
         */
        $syncDigests = null;

        if ($synchronizeFollowers && $profile instanceof Profile && FollowersSyncService::enabled()) {
            try {
                $syncDigests = FollowersSyncService::outboundDigests($profile);
            } catch (Throwable $e) {
                Log::warning('Unable to compute followers synchronization digests', [
                    'profile_id' => $profile->id,
                    'exception' => $e::class,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $blockSyncDigests = null;

        $signer = new DeliverySigner($profile);

        if (BlockSyncService::disclosing()) {
            try {
                $blockSyncDigests = BlockSyncService::outboundDigests();
            } catch (Throwable $e) {
                Log::warning('Unable to compute block synchronization digests', [
                    'exception' => $e::class,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        /*
         * Prepare and sign every delivery before starting the HTTP pool.
         *
         * This prevents a signing or validation error for one destination
         * from corrupting the response/index relationship for other requests.
         */
        $deliveries = [];

        $seen = [];

        /*
         * Host health, collected during the batch and applied once at the
         * end so no database writes happen inside the HTTP phase.
         */
        $hostFailures = [];

        $hostSuccesses = [];

        $hostErrors = [];

        $reasons = [];

        $gate = [];

        $deleting = self::isDelete($activity);

        foreach ($audience as $index => $destination) {
            $domain = null;

            try {
                if (! is_string($destination) || trim($destination) === '') {
                    throw new InvalidDeliveryDestinationException(
                        'ActivityPub inbox URL must be a non-empty string.',
                        Helpers::URL_MALFORMED
                    );
                }

                $domain = DeliveryHostService::domain($destination);

                if ($domain) {
                    $gate[$domain] ??= DeliveryHostService::allows($domain);

                    if (! $gate[$domain]) {
                        $result['skipped']++;

                        continue;
                    }
                }

                $destinationResult = self::validateDestination($destination, $deleting);

                $url = $destinationResult['url'];

                if (! $url) {
                    throw new InvalidDeliveryDestinationException(
                        'Invalid ActivityPub destination URL: '.$destinationResult['reason'],
                        $destinationResult['reason']
                    );
                }

                /*
                 * Avoid delivering the same activity multiple times to the
                 * same inbox when shared inboxes or audience expansion result
                 * in duplicate URLs.
                 */
                if (isset($seen[$url])) {
                    $result['duplicate']++;

                    continue;
                }

                $seen[$url] = true;

                $extraHeaders = [];

                if ($syncDigests !== null) {
                    $syncHeader = FollowersSyncService::header($profile, $url, $syncDigests);

                    if ($syncHeader !== null) {
                        $extraHeaders[FollowersSyncService::HEADER] = $syncHeader;
                    }
                }

                if ($blockSyncDigests !== null) {
                    $blockSyncHeader = BlockSyncService::header($url, $blockSyncDigests);

                    if ($blockSyncHeader !== null) {
                        $extraHeaders[BlockSyncService::HEADER] = $blockSyncHeader;
                    }
                }

                $format = $signer->format($url);

                $headers = self::signedHeaders(
                    $profile,
                    $url,
                    $payload,
                    $extraHeaders,
                    $format,
                    $signer
                );

                $deliveries[] = [
                    'index' => $index,
                    'url' => $url,
                    'domain' => DeliveryHostService::domain($url) ?? $domain,
                    'headers' => $headers,
                    'extra' => $extraHeaders,
                    'format' => $format,
                ];
            } catch (InvalidDeliveryDestinationException $e) {
                /*
                 * Expected churn: dead hosts, banned instances, stale rows.
                 * Reported to the caller, but not worth a warning per inbox
                 * per activity.
                 *
                 * Only host-level reasons count against the domain. A
                 * malformed or banned inbox url describes that one row, and
                 * marking the whole domain unavailable over it suppresses
                 * delivery to every other valid inbox on the same host.
                 */
                $result['invalid']++;

                if ($domain && self::reasonIndictsHost($e->reason)) {
                    $hostFailures[$domain] = true;
                }

                Log::debug('Skipped ActivityPub delivery to invalid inbox', [
                    'profile_id' => $profile->id,
                    'index' => $index,
                    'url' => is_string($destination)
                        ? $destination
                        : null,
                    'reason' => $e->reason,
                    'error' => $e->getMessage(),
                ]);

                if ($onError) {
                    $onError($e, $index);
                }
            } catch (Throwable $e) {
                /*
                 * Anything else here is a signing or serialization problem
                 * on our side and deserves attention.
                 */
                $result['failed']++;

                Log::warning('Unable to prepare ActivityPub delivery', [
                    'profile_id' => $profile->id,
                    'index' => $index,
                    'url' => is_string($destination)
                        ? $destination
                        : null,
                    'exception' => $e::class,
                    'error' => $e->getMessage(),
                ]);

                if ($onError) {
                    $onError($e, $index);
                }
            }
        }

        $result['sent'] = count($deliveries);

        if (! empty($deliveries)) {
            $timeout = self::deliveryTimeout();
            $connectTimeout = self::connectTimeout($timeout);

            /*
             * Each request is named using the original audience index.
             *
             * Laravel's Pool::as() ensures the response can be mapped directly
             * back to that destination even when some audience entries were
             * rejected during validation/signing.
             */
            $responses = self::sendPool(
                $deliveries,
                $payload,
                $timeout,
                $connectTimeout
            );

            $deliveriesByIndex = [];

            foreach ($deliveries as $delivery) {
                $deliveriesByIndex[(string) $delivery['index']] = $delivery;
            }

            $responses = self::retryRejectedSignatures(
                $profile,
                $payload,
                $responses,
                $deliveriesByIndex,
                $timeout,
                $connectTimeout,
                $signer
            );

            foreach ($responses as $index => $response) {
                $delivery = $deliveriesByIndex[(string) $index] ?? null;

                $url = $delivery['url'] ?? null;

                $domain = $delivery['domain'] ?? null;

                if ($response instanceof Throwable) {
                    $result['failed']++;
                    $reason = DeliveryMetricsService::classify($response);
                    $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;

                    if ($domain) {
                        $hostFailures[$domain] = true;
                        $hostErrors[$domain] = DeliveryMetricsService::describe($response);
                    }

                    Log::info('ActivityPub pooled delivery connection failure', [
                        'profile_id' => $profile->id,
                        'index' => $index,
                        'url' => $url,
                        'exception' => $response::class,
                        'error' => $response->getMessage(),
                    ]);

                    if ($onError) {
                        $onError($response, (int) $index);
                    }

                    continue;
                }

                if (! $response instanceof Response) {
                    $result['failed']++;
                    $reasons['other'] = ($reasons['other'] ?? 0) + 1;

                    $exception = new RuntimeException(
                        'Unexpected ActivityPub HTTP pool response type.'
                    );

                    Log::warning('Unexpected ActivityPub pooled delivery response', [
                        'profile_id' => $profile->id,
                        'index' => $index,
                        'url' => $url,
                        'response_type' => get_debug_type($response),
                    ]);

                    if ($onError) {
                        $onError($exception, (int) $index);
                    }

                    continue;
                }

                if (! $response->successful()) {
                    $result['rejected']++;
                    $reason = DeliveryMetricsService::statusReason($response->status());
                    $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;

                    if ($domain) {
                        /*
                         * 5xx means the host is broken or dead behind a
                         * proxy. A 4xx means it answered, so it is reachable
                         * even if the request was not delivered. A 3xx is a
                         * redirect we do not follow: it is neither a success
                         * nor a host failure, so host state is left untouched.
                         */
                        if ($response->serverError()) {
                            $hostFailures[$domain] = true;
                            $hostErrors[$domain] = DeliveryMetricsService::describe($response->status());
                        } elseif (! $response->redirect()) {
                            $hostSuccesses[$domain] = true;
                        }
                    }

                    /*
                     * A redirect is never a delivery here: requests are sent
                     * withoutRedirecting() because the signature covers
                     * (request-target) and Host, so the signed body never
                     * reached an inbox. Surface the misconfiguration.
                     */
                    if ($response->redirect()) {
                        Log::warning('ActivityPub delivery not followed to redirect', [
                            'profile_id' => $profile->id,
                            'index' => $index,
                            'url' => $url,
                            'status' => $response->status(),
                            'location' => $response->header('Location'),
                        ]);
                    } else {
                        self::logFailedResponse(
                            $url,
                            $profile,
                            $response,
                            (int) $index
                        );
                    }

                    if ($onError) {
                        $onError($response, (int) $index);
                    }

                    continue;
                }

                $result['delivered']++;

                if ($domain) {
                    $hostSuccesses[$domain] = true;
                }
            }
        }

        /*
         * A host that answered at all during this batch is reachable, even
         * if another inbox on it failed.
         */
        foreach (array_keys($hostSuccesses) as $domain) {
            unset($hostFailures[$domain]);
        }

        DeliveryHostService::recordFailures(array_keys($hostFailures));

        DeliveryHostService::recordSuccesses(array_keys($hostSuccesses));

        DeliveryHostService::noteErrors(array_intersect_key($hostErrors, $hostFailures));

        DeliveryMetricsService::record($result['delivered'], $reasons);

        return $result;
    }

    private static function concurrency(): int
    {
        return max(
            1,
            (int) config('federation.activitypub.delivery.concurrency', 10)
        );
    }

    /**
     * Validate that the profile is a local, active profile that may be used
     * to sign outgoing ActivityPub requests.
     */
    private static function validateSender(Profile|Group $profile): void
    {
        if ($profile instanceof Group) {
            if (! $profile->local || $profile->status !== null || empty($profile->private_key)) {
                throw new InvalidArgumentException(
                    'Only active local groups with a key can sign outgoing ActivityPub deliveries.'
                );
            }

            return;
        }

        if ($profile->domain !== null) {
            throw new InvalidArgumentException(
                'Remote profiles cannot sign outgoing ActivityPub deliveries.'
            );
        }

        if ($profile->status !== null) {
            throw new InvalidArgumentException(
                'Inactive profiles cannot sign outgoing ActivityPub deliveries.'
            );
        }

        if (empty($profile->private_key)) {
            throw new InvalidArgumentException(
                'ActivityPub sender does not have a private key.'
            );
        }
    }

    /**
     * Whether a validation reason describes the remote host itself.
     */
    private static function reasonIndictsHost(string $reason): bool
    {
        return in_array($reason, self::HOST_LEVEL_REASONS, true);
    }

    /**
     * Validate and normalize an ActivityPub inbox URL.
     *
     * @return array{url: ?string, reason: string}
     */
    private static function validateDestination(string $url, bool $deleting = false): array
    {
        $url = trim($url);

        if ($url === '') {
            return ['url' => null, 'reason' => Helpers::URL_MALFORMED];
        }

        /*
         * Helpers::validateUrlWithReason() provides Pixelfed's SSRF /
         * hostname / federation URL validation, and reports why it refused.
         *
         * Use the normalized URL it returns rather than continuing with the
         * caller-provided value.
         */
        $result = Helpers::validateUrlWithReason($url);

        if (! is_string($result['url']) || $result['url'] === '') {
            return ['url' => null, 'reason' => $result['reason']];
        }

        if (! $deleting && ! FederationPolicy::allowsUrl($result['url'])) {
            return ['url' => null, 'reason' => Helpers::URL_BANNED];
        }

        return $result;
    }

    private static function isDelete(mixed $payload): bool
    {
        if (is_string($payload)) {
            $payload = json_decode($payload, true);
        }

        return is_array($payload) && ($payload['type'] ?? null) === 'Delete';
    }

    /**
     * Serialize an ActivityPub payload exactly once.
     *
     * If a serialized JSON string is explicitly supplied, leave it untouched.
     *
     * @throws JsonException
     */
    private static function serializePayload(mixed $payload): string
    {
        if (is_string($payload)) {
            if ($payload === '') {
                throw new InvalidArgumentException(
                    'ActivityPub payload cannot be empty.'
                );
            }

            /*
             * Ensure caller-provided strings are valid JSON without
             * re-encoding them and changing the bytes that will be signed.
             */
            json_decode($payload, true, 512, JSON_THROW_ON_ERROR);

            return $payload;
        }

        return json_encode(
            $payload,
            JSON_THROW_ON_ERROR
        );
    }

    /**
     * Generate signed HTTP headers for the exact serialized payload.
     *
     * Extra headers become part of the signed header set.
     *
     * @param  array<string, string>  $extraHeaders
     * @return array<string, string>
     */
    private static function signedHeaders(
        Profile|Group $profile,
        string $url,
        string $payload,
        array $extraHeaders = [],
        ?SignatureFormat $format = null,
        ?DeliverySigner $signer = null
    ): array {
        $format ??= $signer?->format($url) ?? SignatureNegotiator::preferred($url);

        $headers = HttpSignature::sign(
            $profile,
            $url,
            $payload,
            [
                'Content-Type' => self::CONTENT_TYPE,
                'User-Agent' => self::userAgent(),
            ] + $extraHeaders,
            $format,
            $signer?->key($format)
        );

        if (empty($headers)) {
            throw new RuntimeException(
                'Unable to generate ActivityPub HTTP signature.'
            );
        }

        /*
         * HttpSignature::sign() currently returns cURL-style:
         *
         * [
         *     "Host: example.org",
         *     "Date: ...",
         *     "Digest: ...",
         *     "Signature: ...",
         * ]
         */
        $headers = self::parseCurlHeaders($headers);

        self::assertRequiredSignatureHeaders($headers, $format);

        return $headers;
    }

    private static function retryWithFormat(
        Profile|Group $profile,
        string $url,
        string $payload,
        array $extraHeaders,
        SignatureFormat $format
    ): ?Response {
        try {
            $response = self::sendRequest(
                $url,
                $payload,
                self::signedHeaders($profile, $url, $payload, $extraHeaders, $format)
            );
        } catch (Throwable $e) {
            Log::info('ActivityPub signature fallback delivery failed', [
                'profile_id' => $profile->id,
                'url' => $url,
                'format' => $format->value,
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        if ($response->successful()) {
            SignatureNegotiator::remember($url, $format);
        }

        return $response;
    }

    private static function sendPool(
        array $deliveries,
        string $payload,
        int $timeout,
        int $connectTimeout,
        bool $retryMoved = true
    ): array {
        $responses = [];

        foreach ($deliveries as $key => $delivery) {
            $options = Helpers::pinnedOptions($delivery['url']);

            if ($options === null) {
                $responses[(string) $delivery['index']] = self::unresolved($delivery['url']);
                unset($deliveries[$key]);

                continue;
            }

            $deliveries[$key]['options'] = $options;
        }

        if ($deliveries === []) {
            return $responses;
        }

        $responses += Http::pool(
            function (HttpPool $pool) use (
                $deliveries,
                $payload,
                $timeout,
                $connectTimeout
            ) {
                foreach ($deliveries as $delivery) {
                    $pool
                        ->as((string) $delivery['index'])
                        ->replaceHeaders($delivery['headers'])
                        ->withOptions($delivery['options'])
                        ->timeout($timeout)
                        ->connectTimeout($connectTimeout)
                        ->withoutRedirecting()
                        ->send('POST', $delivery['url'], [
                            'body' => $payload,
                        ]);
                }
            },
            self::concurrency()
        );

        if (! $retryMoved) {
            return $responses;
        }

        $moved = array_filter(
            $deliveries,
            fn (array $delivery): bool => ($responses[(string) $delivery['index']] ?? null) instanceof Throwable
                && Helpers::refreshHostIps($delivery['url'], $delivery['options'])
        );

        if ($moved === []) {
            return $responses;
        }

        return array_replace(
            $responses,
            self::sendPool($moved, $payload, $timeout, $connectTimeout, false)
        );
    }

    private static function unresolved(string $url): ConnectionException
    {
        return new ConnectionException('Could not resolve host: '.parse_url($url, PHP_URL_HOST));
    }

    private static function retryRejectedSignatures(
        Profile|Group $profile,
        string $payload,
        array $responses,
        array $deliveriesByIndex,
        int $timeout,
        int $connectTimeout,
        ?DeliverySigner $signer = null
    ): array {
        $retries = [];

        foreach ($responses as $index => $response) {
            $delivery = $deliveriesByIndex[(string) $index] ?? null;

            if (! $delivery || ! $response instanceof Response) {
                continue;
            }

            $fallback = SignatureNegotiator::fallback($delivery['format'], $response->status());

            if ($fallback === null) {
                continue;
            }

            try {
                $delivery['headers'] = self::signedHeaders(
                    $profile,
                    $delivery['url'],
                    $payload,
                    $delivery['extra'],
                    $fallback,
                    $signer
                );
            } catch (Throwable) {
                continue;
            }

            $delivery['format'] = $fallback;
            $retries[(string) $index] = $delivery;
        }

        if ($retries === []) {
            return $responses;
        }

        foreach (self::sendPool($retries, $payload, $timeout, $connectTimeout) as $index => $response) {
            $retry = $retries[(string) $index] ?? null;

            if (! $retry || ! $response instanceof Response) {
                continue;
            }

            $responses[$index] = $response;

            if ($response->successful()) {
                SignatureNegotiator::remember($retry['url'], $retry['format']);
            }
        }

        return $responses;
    }

    /**
     * Send a raw, signed ActivityPub POST request.
     */
    private static function sendRequest(
        string $url,
        string $payload,
        array $headers
    ): Response {
        $options = Helpers::pinnedOptions($url);

        if ($options === null) {
            throw self::unresolved($url);
        }

        try {
            return self::post($url, $payload, $headers, $options);
        } catch (ConnectionException $e) {
            if (! Helpers::refreshHostIps($url, $options)) {
                throw $e;
            }

            return self::post($url, $payload, $headers, Helpers::pinnedOptions($url) ?? throw $e);
        }
    }

    private static function post(
        string $url,
        string $payload,
        array $headers,
        array $options
    ): Response {
        $timeout = self::deliveryTimeout();

        return Http::replaceHeaders($headers)
            ->withOptions($options)
            ->timeout($timeout)
            ->connectTimeout(self::connectTimeout($timeout))
            ->withoutRedirecting()
            ->send('POST', $url, [
                /*
                 * Do not use post($url, $data) here.
                 *
                 * The body has already been serialized and signed. Sending
                 * the raw body guarantees Guzzle does not JSON-encode or
                 * otherwise transform it after the Digest was generated.
                 */
                'body' => $payload,
            ]);
    }

    /**
     * Ensure the HTTP signature contains the headers required for a signed
     * ActivityPub POST.
     *
     * @param  array<string, string>  $headers
     */
    private static function assertRequiredSignatureHeaders(array $headers, SignatureFormat $format = SignatureFormat::Cavage): void
    {
        $normalized = array_change_key_case(
            $headers,
            CASE_LOWER
        );

        $requiredHeaders = $format === SignatureFormat::Rfc9421
            ? ['content-digest', 'signature', 'signature-input', 'content-type']
            : ['host', 'date', 'digest', 'signature', 'content-type'];

        foreach ($requiredHeaders as $required) {
            if (
                ! isset($normalized[$required])
                || trim($normalized[$required]) === ''
            ) {
                throw new RuntimeException(
                    "Missing required ActivityPub signature header: {$required}"
                );
            }
        }
    }

    /**
     * Convert cURL-format headers ("Header: value") to an associative array.
     *
     * @param  array<int, string>  $curlHeaders
     * @return array<string, string>
     */
    private static function parseCurlHeaders(array $curlHeaders): array
    {
        $headers = [];

        foreach ($curlHeaders as $header) {
            if (! is_string($header)) {
                continue;
            }

            $position = strpos($header, ':');

            if ($position === false) {
                continue;
            }

            $name = trim(
                substr($header, 0, $position)
            );

            $value = trim(
                substr($header, $position + 1)
            );

            if ($name === '' || $value === '') {
                continue;
            }

            $headers[$name] = $value;
        }

        return $headers;
    }

    private static function userAgent(): string
    {
        $version = config('pixelfed.version');
        $appUrl = config('app.url');

        return "(Pixelfed/{$version}; +{$appUrl})";
    }

    private static function deliveryTimeout(): int
    {
        $timeout = (int) config(
            'federation.activitypub.delivery.timeout',
            30
        );

        return max(1, $timeout);
    }

    private static function connectTimeout(int $timeout): int
    {
        return max(
            1,
            min($timeout, 10)
        );
    }

    private static function logFailedResponse(
        ?string $url,
        Profile|Group $profile,
        Response $response,
        ?int $index = null
    ): void {
        $context = [
            'profile_id' => $profile->id,
            'url' => $url,
            'status' => $response->status(),

            /*
             * Mastodon often returns a useful reason for 400/401/422
             * responses, but cap it so a remote server cannot flood logs.
             */
            'response' => mb_substr(
                $response->body(),
                0,
                2000
            ),
        ];

        if ($index !== null) {
            $context['index'] = $index;
        }

        /*
         * 4xx usually means a signature or compatibility problem worth
         * seeing. 5xx is almost always a broken or dead host and is handled
         * by DeliveryHostService, so keep it out of the warning stream.
         */
        Log::log(
            $response->serverError() ? 'info' : 'warning',
            'ActivityPub delivery rejected by remote server',
            $context
        );
    }
}
