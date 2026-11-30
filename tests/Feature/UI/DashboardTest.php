<?php

use Illuminate\Support\Facades\Redis;

test('the root url redirects to the dashboard', function () {
    $this->get('/')->assertRedirect(route('dashboard'));
});

test('the dashboard can be viewed without logging in', function () {
    // CI has no Redis; the stale-devices card reads it.
    Redis::shouldReceive('zrangebyscore')->andReturn([]);

    $this->get(route('dashboard'))->assertOk();
});
