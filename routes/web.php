<?php

use Digitalku\Modules\Media\Http\Controllers\PrivateFileController;
use Illuminate\Support\Facades\Route;

// Signed, temporary links to private files (MediaItem::url()).
Route::get('media/file/{item}', PrivateFileController::class)->middleware('signed')->whereNumber('item')->name('file');
