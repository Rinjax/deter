<?php

use App\Enums\WeatherWarningEnum;
use App\Models\Device;
use App\Models\Reading;
use Illuminate\Support\Facades\Redis;
use Livewire\Livewire;

/**
 * A reading with calm, mild weather, so only the values a test sets can warn.
 *
 * @param  array<string, mixed>  $values
 */
function calmReading(Device $device, array $values = []): Reading
{
    return Reading::factory()->for($device)->create([
        'temperature_celsius' => 15,
        'wind_speed_ms' => 3,
        'wind_gust_ms' => 5,
        ...$values,
    ]);
}

test('lists devices with a warning, by name, with each warning they have', function () {
    calmReading(Device::factory()->create(['name' => 'Bravo']), ['temperature_celsius' => -2, 'wind_gust_ms' => 20]);
    calmReading(Device::factory()->create(['name' => 'Alpha']), ['temperature_celsius' => 32]);
    calmReading(Device::factory()->create(['name' => 'Calm']));

    $devices = Livewire::test('weather-warnings')->instance()->devices;

    expect(array_column($devices, 'name'))->toBe(['Alpha', 'Bravo'])
        ->and($devices[0]['warnings'])->toBe([WeatherWarningEnum::ExtremeHeat])
        ->and($devices[1]['warnings'])->toBe([WeatherWarningEnum::HighWind, WeatherWarningEnum::Freezing]);
});

test('warns on the worst reading in the window, not only the latest', function () {
    $device = Device::factory()->create();
    calmReading($device, ['recorded_at' => now()->subMinutes(5), 'wind_gust_ms' => 18]);
    calmReading($device, ['recorded_at' => now()]);

    expect(Livewire::test('weather-warnings')->instance()->devices[0]['warnings'])->toBe([WeatherWarningEnum::HighWind]);
});

test('ignores readings older than the window', function () {
    calmReading(Device::factory()->create(), ['recorded_at' => now()->subMinutes(11), 'temperature_celsius' => -5]);

    expect(Livewire::test('weather-warnings')->instance()->devices)->toBe([]);
});

test('a missing value never warns', function () {
    calmReading(Device::factory()->create(), ['temperature_celsius' => null, 'wind_gust_ms' => null]);

    expect(Livewire::test('weather-warnings')->instance()->devices)->toBe([]);
});

test('the thresholds themselves warn', function () {
    calmReading(Device::factory()->create(), [
        'wind_gust_ms' => WeatherWarningEnum::HIGH_WIND_GUST_MS,
        'temperature_celsius' => WeatherWarningEnum::FREEZING_CELSIUS,
    ]);
    calmReading(Device::factory()->create(), ['temperature_celsius' => WeatherWarningEnum::EXTREME_HEAT_CELSIUS]);

    expect(Livewire::test('weather-warnings')->instance()->devices)->toHaveCount(2);
});

test('each device links to its page and shows an icon per warning', function () {
    calmReading(Device::factory()->create(['device_id' => 'ws-00042', 'name' => 'Hilltop']), ['temperature_celsius' => -1]);

    Livewire::test('weather-warnings')
        ->assertSee('Hilltop')
        ->assertSeeHtml('href="'.route('devices.show', 'ws-00042').'"')
        ->assertSeeHtml('data-test="warning-freezing"')
        ->assertDontSeeHtml('data-test="warning-high_wind"');
});

test('says so when there are no warnings', function () {
    Livewire::test('weather-warnings')->assertSee('No weather warnings');
});

test('the dashboard shows the weather warnings card', function () {
    // CI has no Redis; the stale-devices card on the same page reads it.
    Redis::shouldReceive('zrangebyscore')->andReturn([]);

    $this->get(route('dashboard'))->assertOk()->assertSeeLivewire('weather-warnings');
});
