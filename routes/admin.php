<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'media::index')->middleware('can:media.files.view')->name('index');
