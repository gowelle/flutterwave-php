<?php

declare(strict_types=1);

use Gowelle\Flutterwave\Support\IdempotencyKey;

it('generates alphanumeric keys of a valid length', function () {
    $key = IdempotencyKey::generate();

    expect($key)->toMatch('/^[a-f0-9]{32}$/')
        ->and(IdempotencyKey::isValid($key))->toBeTrue()
        ->and(IdempotencyKey::generate())->not->toBe($key);
});

it('derives the same key from the same parts and another from other parts', function () {
    expect(IdempotencyKey::derive('authorization', 'dc_1', '{"otp":"123456"}'))
        ->toBe(IdempotencyKey::derive('authorization', 'dc_1', '{"otp":"123456"}'))
        ->toMatch('/^[a-f0-9]{64}$/')
        ->not->toBe(IdempotencyKey::derive('authorization', 'dc_1', '{"otp":"654321"}'))
        ->not->toBe(IdempotencyKey::derive('authorization', 'dc_2', '{"otp":"123456"}'));
});

it('accepts only alphanumeric ascii keys of 12 to 255 characters', function (string $key, bool $valid) {
    expect(IdempotencyKey::isValid($key))->toBe($valid);
})->with([
    'ulid' => ['01JETPTMWTGIDSOTMEHVKQTG', true],
    '12 characters' => ['abcdefghij12', true],
    '255 characters' => [str_repeat('a', 255), true],
    '11 characters' => ['abcdefghij1', false],
    '256 characters' => [str_repeat('a', 256), false],
    'uuid with hyphens' => ['8f14e45f-ceea-467a-9575-1c2d5a3b6e01', false],
    'underscore' => ['order_123_attempt_2', false],
    'non-ascii letter' => ['ordeř1234567890', false],
]);

it('keeps a valid key and hashes an invalid one', function () {
    expect(IdempotencyKey::normalize('01JETPTMWTGIDSOTMEHVKQTG'))->toBe('01JETPTMWTGIDSOTMEHVKQTG')
        ->and(IdempotencyKey::normalize('order_123_attempt_2'))->toBe(hash('sha256', 'order_123_attempt_2'));
});
