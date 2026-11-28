<?php

test('the root url redirects to the dashboard', function () {
    $this->get('/')->assertRedirect(route('dashboard'));
});

test('the dashboard can be viewed without logging in', function () {
    $this->get(route('dashboard'))->assertOk();
});
