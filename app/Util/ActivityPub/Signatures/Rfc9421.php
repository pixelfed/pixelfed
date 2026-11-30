<?php

namespace App\Util\ActivityPub\Signatures;

use App\Util\ActivityPub\Signatures\Sf\ByteSequence;
use App\Util\ActivityPub\Signatures\Sf\InnerList;
use App\Util\ActivityPub\Signatures\Sf\Item;
use App\Util\ActivityPub\Signatures\Sf\Parser;
use App\Util\ActivityPub\Signatures\Sf\Serializer;
use Stringable;
use Throwable;

final class Rfc9421
{
    public const string LABEL = 'sig1';

    public const int MAX_SIGNATURE_LABELS = 8;

    public const int MAX_COMPONENTS = 32;

    public static function sign(
        SigningKey $key,
        string $method,
        string $url,
        array $headers,
        array $components,
        array $options = []
    ): array {
        $parameters = [
            'created' => (int) ($options['created'] ?? time()),
        ];

        if (isset($options['expires'])) {
            $parameters['expires'] = (int) $options['expires'];
        }

        $parameters['keyid'] = $key->keyId;

        if (($options['alg'] ?? true) !== false) {
            $parameters['alg'] = $key->algorithm->value;
        }

        if (isset($options['tag']) && is_string($options['tag'])) {
            $parameters['tag'] = $options['tag'];
        }

        $items = [];

        foreach (array_values(array_unique(array_map('strtolower', $components))) as $component) {
            $items[] = new Item($component);
        }

        $input = new InnerList($items, $parameters);
        $base = self::signatureBase($input, $method, self::targetUri($url), self::normalizeHeaders($headers));

        if ($base === null) {
            throw new SignatureException('Unable to build the RFC 9421 signature base, a covered component is missing.');
        }

        $label = (string) ($options['label'] ?? self::LABEL);

        return [
            'Signature-Input' => Serializer::dictionary([$label => $input]),
            'Signature' => Serializer::dictionary([$label => new Item(new ByteSequence($key->sign($base)))]),
        ];
    }

    public static function present(array $headers): bool
    {
        $headers = self::normalizeHeaders($headers);

        return isset($headers['signature-input'], $headers['signature'])
            && $headers['signature-input'] !== ''
            && $headers['signature'] !== '';
    }

    public static function inspect(array $headers): ?ParsedSignature
    {
        $headers = self::normalizeHeaders($headers);

        if (! isset($headers['signature-input'], $headers['signature'])) {
            return null;
        }

        try {
            $inputs = Parser::dictionary($headers['signature-input']);
            $signatures = Parser::dictionary($headers['signature']);
        } catch (Throwable) {
            return null;
        }

        $checked = 0;

        foreach ($inputs as $label => $input) {
            if (++$checked > self::MAX_SIGNATURE_LABELS) {
                return null;
            }

            $parsed = self::parsedFrom((string) $label, $input, $signatures[$label] ?? null);

            if ($parsed !== null) {
                return $parsed;
            }
        }

        return null;
    }

    public static function verify(
        ParsedSignature $signature,
        VerificationKey $key,
        string $method,
        string $targetUri,
        array $headers,
        ?string $body,
        array $options = []
    ): bool {
        if (! $signature->isRfc9421() || $signature->input === null) {
            return false;
        }

        if ($signature->keyId !== $key->keyId) {
            return false;
        }

        if (! self::withinTimeWindow($signature, $options)) {
            return false;
        }

        $headers = self::normalizeHeaders($headers);

        if (($options['require_target'] ?? true) && ! self::coversTarget($signature)) {
            return false;
        }

        foreach ((array) ($options['required'] ?? []) as $component) {
            if (! $signature->covers((string) $component)) {
                return false;
            }
        }

        $hasBody = $body !== null && $body !== '';

        if (($options['require_digest'] ?? $hasBody) && ! $signature->covers('content-digest')) {
            return false;
        }

        if ($signature->covers('content-digest') && ! ContentDigest::verify($headers['content-digest'] ?? null, (string) $body)) {
            return false;
        }

        $accepted = $options['accepted'] ?? SignatureAlgorithm::supported();
        $declared = $signature->parameters['alg'] ?? null;
        $algorithm = $key->resolveAlgorithm(is_string($declared) ? $declared : null, $accepted);

        if ($algorithm === null) {
            return false;
        }

        $base = self::signatureBase($signature->input, $method, self::targetUri($targetUri), $headers);

        if ($base === null) {
            return false;
        }

        return $algorithm->verify($base, $signature->signature, $key->publicKey);
    }

    public static function coversTarget(ParsedSignature $signature): bool
    {
        if (! $signature->covers('@method')) {
            return false;
        }

        return $signature->covers('@target-uri')
            || ($signature->covers('@authority') && $signature->covers('@request-target'));
    }

    public static function withinTimeWindow(ParsedSignature $signature, array $options = []): bool
    {
        $now = (int) ($options['now'] ?? time());
        $skew = max(0, (int) ($options['skew'] ?? 3600));
        $maxAge = $options['max_age'] ?? 43200;
        $created = $signature->created();

        if ($created === null || $created > $now + $skew) {
            return false;
        }

        if ($maxAge !== null && $created < $now - max(0, (int) $maxAge)) {
            return false;
        }

        if (array_key_exists('expires', $signature->parameters)) {
            $expires = $signature->expires();

            if ($expires === null || $expires < $created) {
                return false;
            }

            if (($options['check_expires'] ?? true) && $now > $expires + $skew) {
                return false;
            }
        }

        return true;
    }

    public static function signatureBase(InnerList $input, string $method, string $targetUri, array $headers): ?string
    {
        $uri = self::uriParts($targetUri);

        if ($uri === null) {
            return null;
        }

        $lines = [];
        $seen = [];

        foreach ($input->items as $component) {
            if (! $component instanceof Item || ! is_string($component->value) || $component->parameters !== []) {
                return null;
            }

            $name = $component->value;

            if (isset($seen[$name])) {
                return null;
            }

            $seen[$name] = true;
            $value = self::componentValue($name, $method, $targetUri, $uri, $headers);

            if ($value === null) {
                return null;
            }

            $lines[] = Serializer::item($component).': '.$value;
        }

        $lines[] = '"@signature-params": '.Serializer::innerList($input);

        return implode("\n", $lines);
    }

    public static function normalizeHeaders(array $headers): array
    {
        $normalized = [];

        foreach ($headers as $name => $value) {
            if (! is_string($name) || trim($name) === '') {
                continue;
            }

            $values = is_array($value) ? $value : [$value];
            $parts = [];

            foreach ($values as $item) {
                if (is_string($item) || is_int($item) || is_float($item) || $item instanceof Stringable) {
                    $parts[] = trim((string) preg_replace('/\r?\n[ \t]+/', ' ', (string) $item));
                }
            }

            if ($parts === []) {
                continue;
            }

            $key = strtolower(trim($name));
            $normalized[$key] = isset($normalized[$key])
                ? $normalized[$key].', '.implode(', ', $parts)
                : implode(', ', $parts);
        }

        return $normalized;
    }

    public static function targetUri(string $url): string
    {
        $position = strpos($url, '#');

        return $position === false ? $url : substr($url, 0, $position);
    }

    private static function parsedFrom(string $label, mixed $input, mixed $signature): ?ParsedSignature
    {
        if (! $input instanceof InnerList || ! $signature instanceof Item || ! $signature->value instanceof ByteSequence) {
            return null;
        }

        if ($signature->value->value === '' || count($input->items) > self::MAX_COMPONENTS) {
            return null;
        }

        $keyId = $input->parameter('keyid');

        if (! is_string($keyId) || $keyId === '') {
            return null;
        }

        $covered = [];

        foreach ($input->items as $item) {
            if (! $item instanceof Item || ! is_string($item->value) || $item->value === '') {
                return null;
            }

            if ($item->value !== strtolower($item->value)) {
                return null;
            }

            $covered[] = $item->value;
        }

        $parameters = [];

        foreach ($input->parameters as $name => $value) {
            if ($value instanceof ByteSequence) {
                return null;
            }

            $parameters[$name] = $value instanceof Sf\Token ? $value->value : $value;
        }

        if (isset($parameters['created']) && ! is_int($parameters['created'])) {
            return null;
        }

        if (isset($parameters['expires']) && ! is_int($parameters['expires'])) {
            return null;
        }

        $algorithm = $input->parameter('alg');

        return new ParsedSignature(
            format: SignatureFormat::Rfc9421,
            keyId: $keyId,
            covered: $covered,
            algorithm: is_string($algorithm) ? $algorithm : null,
            signature: $signature->value->value,
            parameters: $parameters,
            label: $label,
            input: $input,
        );
    }

    private static function componentValue(string $name, string $method, string $targetUri, array $uri, array $headers): ?string
    {
        return match ($name) {
            '@method' => strtoupper(trim($method)),
            '@target-uri' => $targetUri,
            '@authority' => $uri['authority'],
            '@scheme' => $uri['scheme'],
            '@request-target' => $uri['path'].($uri['query'] !== null ? '?'.$uri['query'] : ''),
            '@path' => $uri['path'],
            '@query' => '?'.($uri['query'] ?? ''),
            default => str_starts_with($name, '@') ? null : ($headers[$name] ?? null),
        };
    }

    private static function uriParts(string $targetUri): ?array
    {
        $parts = parse_url($targetUri);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);

        if (str_contains($host, ':') && ! str_starts_with($host, '[')) {
            $host = '['.$host.']';
        }

        $port = $parts['port'] ?? null;
        $default = ['http' => 80, 'https' => 443][$scheme] ?? null;

        if ($port !== null && $port !== $default) {
            $host .= ':'.$port;
        }

        $path = $parts['path'] ?? '';

        return [
            'scheme' => $scheme,
            'authority' => $host,
            'path' => $path === '' ? '/' : $path,
            'query' => $parts['query'] ?? null,
        ];
    }
}
