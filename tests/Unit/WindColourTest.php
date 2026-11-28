<?php

use App\Support\WindColour;

test('colours a wind speed from green for calm to red at gale force', function (?float $metresPerSecond, string $colour) {
    expect(WindColour::classes($metresPerSecond))->toStartWith("text-{$colour}-");
})->with([
    'calm' => [0.0, 'green'],
    'light breeze' => [5.4, 'green'],
    'moderate breeze' => [5.5, 'yellow'],
    'fresh breeze' => [8.0, 'amber'],
    'strong breeze' => [10.8, 'orange'],
    'just under gale force' => [17.1, 'orange'],
    'gale force' => [17.2, 'red'],
    'no reading' => [null, 'zinc'],
]);
