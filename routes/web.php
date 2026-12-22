<?php

use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Others\SupportDesk\Http\InteractionController;
use Paymenter\Extensions\Others\SupportDesk\SupportDesk;

Route::post('/discord/interactions', InteractionController::class)->name('supportdesk.interactions');

Route::get('/support-window', fn () => response()
    ->view('supportdesk::page')
    ->header('Content-Security-Policy', (new SupportDesk)->framePolicy()))
    ->middleware('web')
    ->name('supportdesk.window');
