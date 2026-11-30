<?php

use App\Support\TemperatureColour;

test('colours a temperature by how hot or cold it is', function (?float $celsius, string $colour) {
    expect(TemperatureColour::classes($celsius))->toStartWith("text-{$colour}-");
})->with([
    'well below freezing' => [-8.0, 'blue'],
    'exactly freezing' => [0.0, 'blue'],
    'just above freezing' => [0.1, 'sky'],
    'cold' => [9.9, 'sky'],
    'mild' => [15.0, 'zinc'],
    'warm' => [20.0, 'orange'],
    'just under extreme heat' => [29.9, 'orange'],
    'extreme heat' => [30.0, 'red'],
    'no reading' => [null, 'zinc'],
]);
