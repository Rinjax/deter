<?php

use App\Models\Device;
use Illuminate\Support\Facades\Redis;
use Livewire\Livewire;

/**
 * @return list<array{0: string, 1: int}>
 */
function firmwareSlices(): array
{
    return collect(Livewire::test('firmware-versions')->instance()->slices)
        ->map(fn (array $slice) => [$slice['label'], $slice['count']])
        ->all();
}

test('counts devices per firmware version, newest first', function () {
    Device::factory()->count(2)->create(['firmware' => '1.3.0']);
    Device::factory()->count(3)->create(['firmware' => '1.10.0']);
    Device::factory()->create(['firmware' => '1.4.2']);

    // 1.10.0 is newer than 1.4.2, which a plain text sort would get wrong.
    expect(firmwareSlices())->toBe([['1.10.0', 3], ['1.4.2', 1], ['1.3.0', 2]]);
});

test('devices with no firmware are counted as unknown', function () {
    Device::factory()->create(['firmware' => '1.4.2']);
    Device::factory()->count(2)->create(['firmware' => null]);

    expect(firmwareSlices())->toBe([['1.4.2', 1], ['Unknown', 2]]);
});

test('the least common versions past the limit share an other slice', function () {
    foreach (['1.0.0' => 1, '1.1.0' => 1, '1.2.0' => 2, '1.3.0' => 2, '1.4.0' => 2, '1.5.0' => 2, '1.6.0' => 2] as $version => $count) {
        Device::factory()->count($count)->create(['firmware' => $version]);
    }

    expect(firmwareSlices())->toBe([
        ['1.6.0', 2], ['1.5.0', 2], ['1.4.0', 2], ['1.3.0', 2], ['1.2.0', 2], ['Other', 2],
    ]);
});

test('shows the total number of devices in the middle of the chart', function () {
    Device::factory()->count(2)->create(['firmware' => '1.3.0']);
    Device::factory()->count(3)->create(['firmware' => '1.4.2']);

    Livewire::test('firmware-versions')->assertSeeHtml('data-test="firmware-total"')->assertSeeInOrder(['5', 'devices', '1.4.2']);
});

test('shows a message instead of the chart when there are no devices', function () {
    Livewire::test('firmware-versions')
        ->assertSee('No devices yet')
        ->assertDontSeeHtml('pieChart(');
});

test('the dashboard shows the firmware chart', function () {
    // CI has no Redis; the stale-devices card on the same page reads it.
    Redis::shouldReceive('zrangebyscore')->andReturn([]);

    Device::factory()->create(['firmware' => '1.4.2']);

    $this->get(route('dashboard'))->assertOk()->assertSeeLivewire('firmware-versions');
});
