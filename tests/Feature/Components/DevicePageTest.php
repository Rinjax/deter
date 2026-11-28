<?php

use App\Enums\WeatherConditionEnum;
use App\Models\Device;
use App\Models\DeviceHealthReport;
use App\Models\HourlyReading;
use App\Models\Reading;
use App\Support\Compass;
use Database\Seeders\HourlyReadingSeeder;
use Livewire\Livewire;

test('a device has its own page, found by its device id', function () {
    $device = Device::factory()->online()->create(['device_id' => 'ws-00042', 'firmware' => '1.4.2']);

    $this->get(route('devices.show', 'ws-00042'))
        ->assertOk()
        ->assertSee($device->name)
        ->assertSee('1.4.2')
        ->assertSeeLivewire('current-weather')
        ->assertSeeLivewire('device-details')
        ->assertSeeLivewire('device-hourly-readings');
});

test('an unknown device id is not found', function () {
    $this->get(route('devices.show', 'ws-99999'))->assertNotFound();
});

test('the map links each device to its page', function () {
    Livewire::test('device-map')->assertSeeHtml('devices\/__device__');
});

test('current weather shows the latest reading', function () {
    $device = Device::factory()->create();
    Reading::factory()->for($device)->create(['recorded_at' => now()->subHour(), 'temperature_celsius' => 3.0]);
    Reading::factory()->for($device)->create([
        'recorded_at' => now(),
        'temperature_celsius' => 12.3,
        'humidity_percent' => 71.0,
        'wind_speed_ms' => 4.0,
        'wind_gust_ms' => 6.5,
        'wind_direction_deg' => 225,
    ]);

    Livewire::test('current-weather', ['device' => $device])
        ->assertSee('12.3°C')
        ->assertSee('Mild')
        ->assertSee('71%')
        ->assertSee('6.5 m/s')
        ->assertSee('from SW')
        ->assertDontSee('3.0°C');
});

test('current weather colours the temperature by how hot or cold it is', function () {
    $device = Device::factory()->create();
    Reading::factory()->for($device)->create(['recorded_at' => now(), 'temperature_celsius' => -4.0]);

    Livewire::test('current-weather', ['device' => $device])
        ->assertSeeHtml('text-blue-600 dark:text-blue-400" data-test="current-temperature"');
});

test('current weather colours the wind and gusts by how strong they are', function () {
    $device = Device::factory()->create();
    Reading::factory()->for($device)->create(['recorded_at' => now(), 'wind_speed_ms' => 3.0, 'wind_gust_ms' => 20.0]);

    Livewire::test('current-weather', ['device' => $device])
        ->assertSeeHtml('text-green-600 dark:text-green-400" data-test="current-wind"')
        ->assertSeeHtml('text-red-600 dark:text-red-500" data-test="current-gusts"');
});

test('current weather says when there are no readings', function () {
    Livewire::test('current-weather', ['device' => Device::factory()->create()])->assertSee('No readings yet.');
});

test('the weather condition is worked out from the reading', function (array $values, WeatherConditionEnum $expected) {
    $reading = Reading::factory()->make([
        'temperature_celsius' => 12.0,
        'humidity_percent' => 70.0,
        'wind_speed_ms' => 3.0,
        'wind_gust_ms' => 5.0,
        ...$values,
    ]);

    expect(WeatherConditionEnum::fromReading($reading))->toBe($expected);
})->with([
    'stormy' => [['wind_gust_ms' => 20.0, 'temperature_celsius' => -2.0], WeatherConditionEnum::Stormy],
    'windy' => [['wind_speed_ms' => 11.0], WeatherConditionEnum::Windy],
    'freezing' => [['temperature_celsius' => -1.0, 'humidity_percent' => 98.0], WeatherConditionEnum::Freezing],
    'misty' => [['humidity_percent' => 96.0], WeatherConditionEnum::Misty],
    'hot' => [['temperature_celsius' => 27.0], WeatherConditionEnum::Hot],
    'cold' => [['temperature_celsius' => 5.0], WeatherConditionEnum::Cold],
    'mild' => [[], WeatherConditionEnum::Mild],
    'missing values' => [['temperature_celsius' => null, 'humidity_percent' => null, 'wind_speed_ms' => null, 'wind_gust_ms' => null], WeatherConditionEnum::Mild],
]);

test('bearings become compass points', function (int $degrees, string $point) {
    expect(Compass::point($degrees))->toBe($point);
})->with([[0, 'N'], [11, 'N'], [12, 'NNE'], [90, 'E'], [225, 'SW'], [349, 'N'], [348, 'NNW']]);

test('the hourly table shows the 12 hours up to the latest one, newest first', function () {
    $device = Device::factory()->create();
    $latest = now()->subDay()->startOfHour();

    foreach (range(0, 14) as $hoursBack) {
        HourlyReading::factory()->for($device)->create(['hour' => $latest->copy()->subHours($hoursBack)]);
    }

    $hours = Livewire::test('device-hourly-readings', ['device' => $device])->get('hours');

    expect($hours)->toHaveCount(12)
        ->and($hours->first()->hour->equalTo($latest))->toBeTrue()
        ->and($hours->last()->hour->equalTo($latest->copy()->subHours(11)))->toBeTrue();
});

test('the hourly table says when there is nothing to show', function () {
    Livewire::test('device-hourly-readings', ['device' => Device::factory()->create()])->assertSee('No hourly readings yet.');
});

test('the hourly seeder rolls raw readings up by hour', function () {
    $device = Device::factory()->create();
    $hour = now()->subHours(2)->startOfHour();

    $readings = [
        [0, 10.0, 60.0, 2.0, 3.0, 350],
        [1, 14.0, 70.0, 4.0, 9.0, 10],
        [61, 8.0, 80.0, 1.0, 1.5, 90],
    ];

    foreach ($readings as [$minutes, $temperature, $humidity, $speed, $gust, $direction]) {
        Reading::factory()->for($device)->create([
            'recorded_at' => $hour->copy()->addMinutes($minutes),
            'temperature_celsius' => $temperature,
            'humidity_percent' => $humidity,
            'wind_speed_ms' => $speed,
            'wind_gust_ms' => $gust,
            'wind_direction_deg' => $direction,
        ]);
    }

    $this->seed(HourlyReadingSeeder::class);

    $hours = HourlyReading::query()->orderBy('hour')->get();

    expect($hours)->toHaveCount(2)
        ->and($hours[0]->only([
            'reading_count', 'temperature_celsius_min', 'temperature_celsius_avg', 'temperature_celsius_max',
            'humidity_percent_avg', 'wind_speed_ms_avg', 'wind_gust_ms_max', 'wind_direction_deg_avg',
        ]))->toBe([
            'reading_count' => 2,
            'temperature_celsius_min' => 10.0,
            'temperature_celsius_avg' => 12.0,
            'temperature_celsius_max' => 14.0,
            'humidity_percent_avg' => 65.0,
            'wind_speed_ms_avg' => 3.0,
            'wind_gust_ms_max' => 9.0,
            'wind_direction_deg_avg' => 0,
        ])
        ->and($hours[1]->reading_count)->toBe(1)
        ->and($hours[1]->hour->equalTo($hour->copy()->addHour()))->toBeTrue();
});

test('the device page shows the health charts', function () {
    $device = Device::factory()->create(['device_id' => 'ws-00042']);

    $this->get(route('devices.show', 'ws-00042'))->assertSeeLivewire('device-health-charts');
});

test('the health charts cover the 48 hours up to the latest report, oldest first', function () {
    $device = Device::factory()->create();
    $latest = now()->subDays(3)->startOfHour();

    // Every 15 minutes for 50 hours back from the latest report.
    foreach (range(0, 200) as $step) {
        DeviceHealthReport::factory()->for($device)->create([
            'reported_at' => $latest->copy()->subMinutes($step * 15),
            'battery_percent' => 80,
            'rssi_dbm' => -70,
        ]);
    }

    $series = Livewire::test('device-health-charts', ['device' => $device])->get('series');

    expect($series['battery'])->toHaveCount(192)
        ->and($series['battery'][0]['x'])->toBe($latest->copy()->subHours(48)->addMinutes(15)->getTimestampMs())
        ->and(end($series['battery'])['x'])->toBe($latest->getTimestampMs())
        ->and($series['signal'][0]['y'])->toBe(-70);
});

test('the health charts draw each check threshold', function () {
    config(['checks.low_battery.threshold_percent' => 25, 'checks.weak_signal.threshold_dbm' => -95]);
    $device = Device::factory()->create();
    DeviceHealthReport::factory()->for($device)->create();

    $charts = Livewire::test('device-health-charts', ['device' => $device])->get('charts');

    expect($charts['battery']['options']['threshold'])->toBe(25)
        ->and($charts['signal']['options']['threshold'])->toBe(-95);
});

test('the health charts explain when there is nothing to draw', function () {
    $mainsPowered = Device::factory()->create();
    DeviceHealthReport::factory()->for($mainsPowered)->create(['battery_percent' => null]);

    Livewire::test('device-health-charts', ['device' => Device::factory()->create()])
        ->assertSee('No health reports yet.');

    Livewire::test('device-health-charts', ['device' => $mainsPowered])
        ->assertSee('No battery level reported.')
        ->assertDontSee('No signal strength reported.');
});
