<?php

declare(strict_types=1);

use Gowelle\Flutterwave\Exceptions\RateLimitException;
use Gowelle\Flutterwave\Support\RateLimiter;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    config(['flutterwave.rate_limit.enabled' => true]);
    Cache::flush();
});

it('refuses more than the most in one window, and starts over after it', function () {
    $limiter = new RateLimiter(2, 60);
    $limiter->attempt();
    $limiter->attempt();
    expect(fn () => $limiter->attempt())->toThrow(RateLimitException::class);

    $this->travel(61)->seconds();
    $limiter->attempt();
    expect($limiter->remaining())->toBe(1);
});

it('does not block steady traffic that stays under the limit', function () {
    $limiter = new RateLimiter(3, 60);

    // Two a minute for ten minutes. Each request used to push the end of the window ahead of itself.
    foreach (range(1, 20) as $request) {
        $limiter->attempt();
        $this->travel(30)->seconds();
    }

    expect($limiter->remaining())->toBeGreaterThan(0);
});

it('gives a window that expired between two steps an end again', function () {
    // The count is there when it is read and gone when it is raised.
    Cache::shouldReceive('add')->once()->andReturn(false);
    Cache::shouldReceive('get')->once()->andReturn(1);
    Cache::shouldReceive('increment')->once()->andReturn(1);
    Cache::shouldReceive('put')->once()->with('flutterwave:ratelimit:global', 1, 60);

    (new RateLimiter(3, 60))->attempt();
});
