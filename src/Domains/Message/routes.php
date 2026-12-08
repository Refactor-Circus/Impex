<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\Impex\Domains\Message\Http\Controllers\MessageController;

Route::get('messages', [MessageController::class, 'index'])->name('messages.index');
Route::get('messages/{message}', [MessageController::class, 'show'])->name('messages.show');
Route::get('messages/{message}/body', [MessageController::class, 'body'])->name('messages.body.show');
Route::post('messages/{message}/replay', [MessageController::class, 'replay'])->name('messages.replay');
