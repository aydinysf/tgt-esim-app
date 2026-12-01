<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\WebhookController;
use App\Http\Controllers\StripeWebhookController;

Route::post('/tgt/webhook', [WebhookController::class, 'handle']);
Route::post('/stripe/webhook', [StripeWebhookController::class, 'handle']);
