<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::view('dashboard', 'dashboard')->name('dashboard');

Route::view('map', 'map')->name('map');
