<?php

use App\Models\Device;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::view('dashboard', 'dashboard')->name('dashboard');

Route::view('map', 'map')->name('map');

// Before devices/{device}, which would otherwise take "old-firmware" as a device id.
Route::view('devices/old-firmware', 'old-firmware')->name('devices.old-firmware');

Route::get('devices/{device:device_id}', fn (Device $device) => view('device', ['device' => $device]))->name('devices.show');
