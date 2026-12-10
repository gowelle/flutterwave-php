<?php

declare(strict_types=1);

namespace Gowelle\Flutterwave\Support;

use Illuminate\Support\Str;

/**
 * Values for Flutterwave's X-Idempotency-Key header, which must be alphanumeric ASCII only and
 * 12 to 255 characters long. A UUID with its hyphens is not accepted.
 */
final class IdempotencyKey
{
    private const string VALID = '/^[A-Za-z0-9]{12,255}$/';

    /**
     * A fresh random key: a UUID without its hyphens (32 hex characters).
     */
    public static function generate(): string
    {
        return str_replace('-', '', Str::uuid()->toString());
    }

    /**
     * A key that is the same for the same parts, so a retry of the same request replays it
     * (64 hex characters).
     */
    public static function derive(string ...$parts): string
    {
        return hash('sha256', implode("\x1f", $parts));
    }

    /**
     * The key as given when Flutterwave accepts it; otherwise its SHA-256 hex, which keeps a
     * retried request on the same key (a UUID, `order_123_attempt_2`, a too-short id).
     */
    public static function normalize(string $key): string
    {
        return self::isValid($key) ? $key : hash('sha256', $key);
    }

    public static function isValid(string $key): bool
    {
        return preg_match(self::VALID, $key) === 1;
    }
}
