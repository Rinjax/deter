<?php

use App\Models\Device;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::view('dashboard', 'dashboard')->name('dashboard');

Route::view('map', 'map')->name('map');

Route::get('devices/{device:device_id}', fn (Device $device) => view('device', ['device' => $device]))->name('devices.show');
