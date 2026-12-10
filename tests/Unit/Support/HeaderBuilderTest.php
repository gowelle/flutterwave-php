<?php

declare(strict_types=1);

use Gowelle\Flutterwave\Data\FlutterwaveConfig;
use Gowelle\Flutterwave\Enums\FlutterwaveEnvironment;
use Gowelle\Flutterwave\Objects\Wavable;
use Gowelle\Flutterwave\Support\HeaderBuilder;

it('adds x-scenario-key header in staging when wavable has scenario key', function () {
    $config = new FlutterwaveConfig(
        clientId: 'test_client_id',
        clientSecret: 'test_client_secret',
        secretHash: 'test_secret_hash',
        environment: FlutterwaveEnvironment::STAGING,
    );

    $builder = new HeaderBuilder($config);
    $headers = $builder->build(new Wavable('idem-123', 'trace-123', 'scenario:manual_review'));

    expect($headers['X-Scenario-Key'])->toBe('scenario:manual_review');
});

it('omits x-scenario-key header in production even when wavable has scenario key', function () {
    $config = new FlutterwaveConfig(
        clientId: 'test_client_id',
        clientSecret: 'test_client_secret',
        secretHash: 'test_secret_hash',
        environment: FlutterwaveEnvironment::PRODUCTION,
    );

    $builder = new HeaderBuilder($config);
    $headers = $builder->build(new Wavable('idem-123', 'trace-123', 'scenario:manual_review'));

    expect($headers)->not->toHaveKey('X-Scenario-Key');
});

it('sends only idempotency keys flutterwave accepts: alphanumeric, 12 to 255 characters', function () {
    $builder = new HeaderBuilder(new FlutterwaveConfig('id', 'secret', 'hash', FlutterwaveEnvironment::STAGING));

    // Valid keys pass through as they are.
    expect($builder->build(new Wavable('01JETPTMWTgidsotmEhVkQTG', 'trace'))['X-Idempotency-Key'])->toBe('01JETPTMWTgidsotmEhVkQTG');

    // A UUID, a key with underscores, or a too-short one becomes the same SHA-256 hex every time.
    foreach (['8f14e45f-ceea-467a-9575-1c2d5a3b6e01', 'order_123_attempt_2', 'abc'] as $given) {
        $sent = $builder->build(new Wavable($given, 'trace'))['X-Idempotency-Key'];

        expect($sent)->toMatch('/^[a-f0-9]{64}$/')
            ->and($sent)->toBe(hash('sha256', $given))
            ->and($builder->fromArray(['X-Idempotency-Key' => $given])['X-Idempotency-Key'])->toBe($sent);
    }

    // A generated key has no hyphens.
    expect($builder->build()['X-Idempotency-Key'])->toMatch('/^[a-f0-9]{32}$/');
});
